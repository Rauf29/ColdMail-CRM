<?php

namespace App\Http\Controllers;

use App\Models\CampaignRecipient;
use App\Models\Contact;
use App\Models\Suppression;
use Illuminate\Http\Request;

class PublicUnsubscribeController extends Controller
{
    public function unsubscribe(Request $request, string $token)
    {
        // 1. O(1) indexed lookup by HMAC unsubscribe_token
        $targetContact = Contact::where('unsubscribe_token', $token)->first();

        // 2. Fallback ONLY for legacy 40-char sha1 links from older sent emails
        if (!$targetContact && strlen($token) === 40) {
            $appKey = config('app.key');
            Contact::select(['id', 'user_id', 'email', 'unsubscribe_token'])->chunkById(200, function ($contacts) use ($token, $appKey, &$targetContact) {
                foreach ($contacts as $contact) {
                    if (hash_equals(sha1($contact->email . $appKey), $token)) {
                        $targetContact = $contact;
                        return false;
                    }
                }
                return true;
            });
        }

        if (!$targetContact) {
            return response()->view('public.unsubscribed', [
                'contact' => null,
                'already' => true,
            ], 404);
        }

        // Anti-Scanner Protection:
        // Antivirus bots / security crawlers (Proofpoint, Defender, Barracuda) pre-scan URLs via HTTP GET.
        // If it's a GET request, DO NOT unsubscribe immediately.
        // Show confirmation page for human, or already-unsubscribed state if previously unsubscribed.
        if ($request->isMethod('get')) {
            $isAlreadySuppressed = Suppression::isSuppressed($targetContact->user_id, $targetContact->email)
                || $targetContact->lead_status === 'unsubscribed';

            if ($isAlreadySuppressed) {
                return view('public.unsubscribed', [
                    'contact' => $targetContact,
                    'already' => true,
                ]);
            }

            return view('public.confirm_unsubscribe', [
                'contact' => $targetContact,
                'token' => $token,
            ]);
        }

        // On POST: Real human confirmation or RFC 8058 One-Click POST header
        Suppression::suppress($targetContact->user_id, $targetContact->email, 'unsubscribed', 'public_link');
        $targetContact->update(['lead_status' => 'unsubscribed']);

        // Cancel any ongoing campaign steps
        CampaignRecipient::where('contact_id', $targetContact->id)
            ->whereIn('status', ['queued', 'in_progress'])
            ->update([
                'status' => 'unsubscribed',
                'stopped_reason' => 'Recipient confirmed unsubscribe',
            ]);

        // RFC 8058 One-Click Unsubscribe POST expects 200 OK plain response
        if ($request->hasHeader('List-Unsubscribe-Post') || $request->input('List-Unsubscribe') === 'One-Click' || $request->wantsJson()) {
            return response('Unsubscribed', 200)->header('Content-Type', 'text/plain');
        }

        return view('public.unsubscribed', [
            'contact' => $targetContact,
            'already' => false,
        ]);
    }
}
