<?php

namespace App\Http\Controllers;

use App\Models\Mailbox;
use App\Services\Campaigns\DeliverabilityService;
use App\Services\Campaigns\RampService;
use App\Services\Mailboxes\GoogleOAuthService;
use App\Services\Mailboxes\MailboxProviderInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class MailboxController extends Controller
{
    public function __construct(
        protected GoogleOAuthService $oauthService,
        protected RampService $rampService,
        protected MailboxProviderInterface $mailboxProvider
    ) {}

    public function index()
    {
        $mailboxes = Mailbox::where('user_id', Auth::id())->with('dailyStats')->latest()->get();
        return view('mailboxes.index', compact('mailboxes'));
    }

    public function connect()
    {
        $clientId = config('services.google.client_id', env('GOOGLE_CLIENT_ID'));
        if (empty($clientId)) {
            return redirect()->route('mailboxes.index')->with('error', 'Google Client ID missing! Please add GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET to your .env file.');
        }

        $state = Str::random(40);
        session(['google_oauth_state' => $state]);
        $authUrl = $this->oauthService->getAuthUrl($state);
        return redirect()->away($authUrl);
    }

    public function callback(Request $request)
    {
        if ($request->has('error')) {
            return redirect()->route('mailboxes.index')->with('error', 'Google OAuth canceled: ' . $request->error);
        }

        $expectedState = (string) session()->pull('google_oauth_state', '');
        $actualState = (string) $request->get('state', '');
        if ($expectedState === '' || !hash_equals($expectedState, $actualState)) {
            return redirect()->route('mailboxes.index')->with('error', 'OAuth state verification failed (CSRF protection). Please try connecting again.');
        }

        $code = $request->get('code');
        if (!$code) {
            return redirect()->route('mailboxes.index')->with('error', 'No authorization code received.');
        }

        try {
            $tokens = $this->oauthService->exchangeCode($code);

            $mailbox = Mailbox::updateOrCreate(
                ['email_address' => $tokens['email']],
                [
                    'user_id' => Auth::id(),
                    'provider' => 'gmail',
                    'encrypted_access_token' => $tokens['access_token'],
                    'encrypted_refresh_token' => $tokens['refresh_token'] ?? null,
                    'token_expires_at' => now()->addSeconds($tokens['expires_in']),
                    'connection_status' => 'connected',
                    'warmup_confirmed_at' => now(),
                    'paused_reason' => null,
                ]
            );

            if (!$mailbox->ramp_started_at) {
                $this->rampService->initializeRamp($mailbox);
            }

            return redirect()->route('mailboxes.index')->with('status', "Mailbox {$mailbox->email_address} connected successfully!");
        } catch (\Throwable $e) {
            return redirect()->route('mailboxes.index')->with('error', 'Connection failed: ' . $e->getMessage());
        }
    }

    public function togglePause(Mailbox $mailbox)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        if ($mailbox->connection_status === 'paused') {
            $mailbox->update(['connection_status' => 'connected', 'paused_reason' => null]);
            $msg = "Mailbox {$mailbox->email_address} resumed.";
        } else {
            $mailbox->update(['connection_status' => 'paused', 'paused_reason' => 'Manually paused by user']);
            $msg = "Mailbox {$mailbox->email_address} paused.";
        }

        return back()->with('status', $msg);
    }

    public function updateCustomCap(Request $request, Mailbox $mailbox)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'custom_cap' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $mailbox->update([
            'custom_cap' => $validated['custom_cap'] ?: null,
        ]);

        return back()->with('status', "Daily cap updated for {$mailbox->email_address}.");
    }

    public function updateSignature(Request $request, Mailbox $mailbox)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'signature' => ['nullable', 'string', 'max:2000'],
        ]);

        $mailbox->update([
            'signature' => $validated['signature'] ?: null,
        ]);

        return back()->with('status', "Email signature updated for {$mailbox->email_address}.");
    }

    public function storeWebmail(Request $request)
    {
        $validated = $request->validate([
            'email_address' => ['required', 'email', 'max:255', 'unique:mailboxes,email_address'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'smtp_host' => ['required', 'string', 'max:255'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', 'string', 'in:tls,ssl,none'],
            'smtp_username' => ['required', 'string', 'max:255'],
            'smtp_password' => ['required', 'string', 'max:255'],
            'imap_host' => ['nullable', 'string', 'max:255'],
            'imap_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['nullable', 'string', 'in:ssl,tls,none'],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_password' => ['nullable', 'string', 'max:255'],
        ]);

        $mailbox = Mailbox::create([
            'user_id' => Auth::id(),
            'provider' => 'webmail',
            'email_address' => $validated['email_address'],
            'from_name' => $validated['from_name'] ?: null,
            'smtp_host' => $validated['smtp_host'],
            'smtp_port' => (int) $validated['smtp_port'],
            'smtp_encryption' => $validated['smtp_encryption'],
            'smtp_username' => $validated['smtp_username'],
            'encrypted_smtp_password' => $validated['smtp_password'],
            'imap_host' => $validated['imap_host'] ?? null,
            'imap_port' => !empty($validated['imap_port']) ? (int) $validated['imap_port'] : null,
            'imap_encryption' => $validated['imap_encryption'] ?? 'ssl',
            'imap_username' => $validated['imap_username'] ?? null,
            'encrypted_imap_password' => $validated['imap_password'] ?? null,
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
            'warmup_confirmed_at' => now(),
        ]);

        $this->rampService->initializeRamp($mailbox);

        return redirect()->route('mailboxes.index')->with('status', "Custom Webmail {$mailbox->email_address} connected successfully!");
    }

    public function testConnection(Mailbox $mailbox)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        $result = $this->mailboxProvider->testConnection($mailbox);

        if ($result['success']) {
            return back()->with('status', "Connection verified! Mailbox: {$result['email']} (Provider: " . strtoupper($mailbox->provider) . ")");
        }

        return back()->with('error', "Connection test failed: {$result['error']}");
    }

    public function destroy(Mailbox $mailbox)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        $email = $mailbox->email_address;
        $mailbox->delete();
        return redirect()->route('mailboxes.index')->with('status', "Mailbox {$email} disconnected.");
    }

    public function checkDns(Mailbox $mailbox, DeliverabilityService $deliverability)
    {
        abort_unless($mailbox->user_id === Auth::id(), 403);

        return response()->json($deliverability->checkDomainDns($mailbox->email_address));
    }
}
