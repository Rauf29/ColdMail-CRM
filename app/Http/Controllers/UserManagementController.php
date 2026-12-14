<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Calling\TwilioVoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserManagementController extends Controller
{
    public function __construct(
        protected TwilioVoiceService $twilioService
    ) {}

    /**
     * Display Team Members & Twilio Phone Number Assignment console.
     */
    public function index()
    {
        $users = User::withCount([
            'assignedContacts',
            'callLogs as calls_today_count' => fn ($q) => $q->whereDate('created_at', today()),
            'callLogs as total_calls_count',
        ])
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $twilioResult = $this->twilioService->listAccountPhoneNumbers(false);
        $twilioNumbers = $twilioResult['numbers'] ?? [];
        $twilioError = ($twilioResult['success'] ?? false) ? null : ($twilioResult['error'] ?? null);
        $globalCallerId = $this->twilioService->getCallerId();

        // Ensure global Caller ID is visible in the list even if Twilio API is unreachable
        if (empty($twilioNumbers) && !empty($globalCallerId)) {
            $twilioNumbers[] = [
                'sid' => null,
                'phone_number' => $globalCallerId,
                'friendly_name' => 'Default System Caller ID',
                'voice_enabled' => true,
                'sms_enabled' => true,
            ];
        }

        // Map normalized digits => owning User for Available / Assigned indicators
        $numberAssignments = [];
        foreach ($users as $u) {
            $digits = $this->twilioService->normalizeDigits($u->twilio_phone_number);
            if (!empty($digits)) {
                $numberAssignments[$digits] = $u;
            }
        }

        $timezones = [
            'Asia/Dhaka' => 'Asia/Dhaka (BST)',
            'America/New_York' => 'America/New_York (EST/EDT)',
            'America/Chicago' => 'America/Chicago (CST/CDT)',
            'America/Denver' => 'America/Denver (MST/MDT)',
            'America/Los_Angeles' => 'America/Los_Angeles (PST/PDT)',
            'Europe/London' => 'Europe/London (GMT/BST)',
            'UTC' => 'UTC',
        ];

        return view('users.index', compact(
            'users',
            'twilioNumbers',
            'twilioError',
            'numberAssignments',
            'globalCallerId',
            'timezones'
        ));
    }

    /**
     * Create a new Team Member (Agent or Admin).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => 'required|string|min:6|max:120',
            'role' => 'required|in:admin,agent',
            'timezone' => 'nullable|string|max:64',
            'twilio_phone_number' => 'nullable|string|max:32',
        ]);

        $phone = trim((string) ($validated['twilio_phone_number'] ?? '')) ?: null;
        if ($phone) {
            $conflict = $this->findPhoneConflict($phone);
            if ($conflict) {
                return back()->withErrors([
                    'twilio_phone_number' => "Twilio number {$phone} is already assigned to {$conflict->name}.",
                ])->withInput();
            }
        }

        User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'timezone' => $validated['timezone'] ?: 'Asia/Dhaka',
            'twilio_phone_number' => $phone,
            'is_active' => true,
        ]);

        return redirect()->route('users.index')->with('status', "Team member {$validated['name']} created successfully.");
    }

    /**
     * Update an existing Team Member's profile, role, or assigned Twilio number.
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:6|max:120',
            'role' => 'required|in:admin,agent',
            'timezone' => 'nullable|string|max:64',
            'twilio_phone_number' => 'nullable|string|max:32',
        ]);

        if ($user->id === Auth::id() && $validated['role'] !== 'admin') {
            return back()->withErrors(['role' => 'You cannot remove your own Admin role.']);
        }

        $phone = trim((string) ($validated['twilio_phone_number'] ?? '')) ?: null;
        if ($phone) {
            $conflict = $this->findPhoneConflict($phone, $user->id);
            if ($conflict) {
                return back()->withErrors([
                    'twilio_phone_number' => "Twilio number {$phone} is already assigned to {$conflict->name}.",
                ]);
            }
        }

        $data = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'role' => $validated['role'],
            'timezone' => $validated['timezone'] ?: ($user->timezone ?? 'Asia/Dhaka'),
            'twilio_phone_number' => $phone,
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return redirect()->route('users.index')->with('status', "{$user->name} updated successfully.");
    }

    /**
     * Enable or disable a Team Member's login access.
     */
    public function toggleActive(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->withErrors(['user' => 'You cannot deactivate your own Admin account.']);
        }

        $user->update(['is_active' => !$user->is_active]);
        $state = $user->is_active ? 'activated' : 'deactivated';

        return redirect()->route('users.index')->with('status', "{$user->name} has been {$state}.");
    }

    /**
     * Fetch all Twilio numbers and auto-configure their Voice TwiML App & SMS webhooks.
     */
    public function syncTwilioNumbers()
    {
        $res = $this->twilioService->listAccountPhoneNumbers(true);

        if (!($res['success'] ?? false)) {
            return redirect()->route('users.index')->withErrors([
                'twilio' => $res['error'] ?? 'Could not sync Twilio numbers.',
            ]);
        }

        $total = count($res['numbers'] ?? []);
        $configured = (int) ($res['synced_count'] ?? 0);

        return redirect()->route('users.index')->with(
            'status',
            "Synced {$total} Twilio number(s) from your account" . ($configured > 0 ? " and auto-configured Voice + SMS webhooks on {$configured} number(s)." : '.')
        );
    }

    protected function findPhoneConflict(string $phone, ?int $ignoreUserId = null): ?User
    {
        $targetDigits = $this->twilioService->normalizeDigits($phone);
        if (empty($targetDigits)) {
            return null;
        }

        return User::whereNotNull('twilio_phone_number')
            ->where('twilio_phone_number', '!=', '')
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->get()
            ->first(fn (User $u) => $this->twilioService->normalizeDigits($u->twilio_phone_number) === $targetDigits);
    }
}
