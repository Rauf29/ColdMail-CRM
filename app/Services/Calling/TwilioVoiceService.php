<?php

namespace App\Services\Calling;

use App\Models\SystemSetting;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TwilioVoiceService
{
    public function getAccountSid(): string
    {
        return trim((string) (SystemSetting::get('twilio_account_sid') ?: config('services.twilio.account_sid', '')));
    }

    public function getAuthToken(): string
    {
        return trim((string) (SystemSetting::get('twilio_auth_token') ?: config('services.twilio.auth_token', '')));
    }

    public function getApiKeySid(): string
    {
        return trim((string) (SystemSetting::get('twilio_api_key_sid') ?: config('services.twilio.api_key_sid', '')));
    }

    public function getApiKeySecret(): string
    {
        return trim((string) (SystemSetting::get('twilio_api_key_secret') ?: config('services.twilio.api_key_secret', '')));
    }

    public function getTwimlAppSid(): string
    {
        return trim((string) (SystemSetting::get('twilio_twiml_app_sid') ?: config('services.twilio.twiml_app_sid', '')));
    }

    public function getCallerId(): string
    {
        return trim((string) (SystemSetting::get('twilio_caller_id') ?: config('services.twilio.caller_id', '')));
    }

    /**
     * Get the effective Twilio Caller ID for a specific user.
     * Agents must have their own assigned number; only Admins fall back to the global Caller ID.
     */
    public function getCallerIdForUser(?\App\Models\User $user = null): string
    {
        if ($user) {
            $personal = trim((string) $user->twilio_phone_number);
            if (!empty($personal)) {
                return $personal;
            }

            if (!$user->isAdmin()) {
                return '';
            }
        }

        return $this->getCallerId();
    }

    /**
     * Normalize a phone string to digits (last 10 digits for US/CA comparison).
     */
    public function normalizeDigits(?string $phone): string
    {
        $digits = preg_replace('/[^\d]/', '', (string) $phone);
        if (strlen($digits) > 10 && str_starts_with($digits, '1')) {
            return substr($digits, -10);
        }

        return $digits;
    }

    /**
     * Resolve which active user owns a given Twilio phone number.
     */
    public function resolveUserByTwilioNumber(?string $number): ?\App\Models\User
    {
        $targetDigits = $this->normalizeDigits($number);
        if (empty($targetDigits)) {
            return null;
        }

        $users = \App\Models\User::where('is_active', true)
            ->whereNotNull('twilio_phone_number')
            ->where('twilio_phone_number', '!=', '')
            ->get();

        foreach ($users as $user) {
            if ($this->normalizeDigits($user->twilio_phone_number) === $targetDigits) {
                return $user;
            }
        }

        // Fall back to Admin if the number matches the global system Caller ID
        $globalDigits = $this->normalizeDigits($this->getCallerId());
        if (!empty($globalDigits) && $globalDigits === $targetDigits) {
            return \App\Models\User::where('role', 'admin')
                ->where('is_active', true)
                ->first() ?? \App\Models\User::where('is_active', true)->first();
        }

        return null;
    }

    /**
     * Fetch all IncomingPhoneNumbers from the connected Twilio account,
     * optionally configuring their Voice TwiML App & SMS webhook URLs.
     */
    public function listAccountPhoneNumbers(bool $syncWebhooks = false): array
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();

        if (empty($accountSid) || empty($authToken)) {
            return [
                'success' => false,
                'error' => 'Twilio Account SID or Auth Token is not configured.',
                'numbers' => [],
                'synced_count' => 0,
            ];
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(10)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/IncomingPhoneNumbers.json", [
                    'PageSize' => 100,
                ]);

            if (!$res->successful()) {
                return [
                    'success' => false,
                    'error' => $res->json('message') ?? 'Failed to fetch Twilio phone numbers.',
                    'numbers' => [],
                    'synced_count' => 0,
                ];
            }

            $rawNumbers = $res->json('incoming_phone_numbers') ?? [];
            $appSid = $this->getTwimlAppSid();
            $smsUrl = url('/webhooks/twilio/sms');
            $isLocal = str_contains($smsUrl, '127.0.0.1') || str_contains($smsUrl, 'localhost');
            $syncedCount = 0;
            $numbers = [];

            foreach ($rawNumbers as $pn) {
                $pnSid = $pn['sid'] ?? null;
                $phoneNumber = $pn['phone_number'] ?? '';
                if (empty($phoneNumber)) {
                    continue;
                }

                if ($syncWebhooks && $pnSid && !$isLocal) {
                    $updatePayload = [
                        'SmsUrl' => $smsUrl,
                        'SmsMethod' => 'POST',
                    ];
                    if (!empty($appSid)) {
                        $updatePayload['VoiceApplicationSid'] = $appSid;
                    }

                    $updRes = Http::withBasicAuth($accountSid, $authToken)
                        ->asForm()
                        ->timeout(8)
                        ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/IncomingPhoneNumbers/{$pnSid}.json", $updatePayload);

                    if ($updRes->successful()) {
                        $syncedCount++;
                    }
                }

                $numbers[] = [
                    'sid' => $pnSid,
                    'phone_number' => $phoneNumber,
                    'friendly_name' => $pn['friendly_name'] ?? $phoneNumber,
                    'voice_enabled' => (bool) ($pn['capabilities']['voice'] ?? true),
                    'sms_enabled' => (bool) ($pn['capabilities']['sms'] ?? true),
                ];
            }

            return [
                'success' => true,
                'numbers' => $numbers,
                'synced_count' => $syncedCount,
            ];
        } catch (\Throwable $e) {
            Log::warning('Twilio listAccountPhoneNumbers failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'numbers' => [],
                'synced_count' => 0,
            ];
        }
    }

    public function isConfigured(): bool
    {
        return !empty($this->getAccountSid())
            && !empty($this->getApiKeySid())
            && !empty($this->getApiKeySecret())
            && !empty($this->getTwimlAppSid())
            && !empty($this->getCallerId());
    }

    /**
     * Validate Twilio X-Twilio-Signature header (HMAC-SHA1 timing-safe verification).
     */
    public function validateSignature(string $url, array $postData, ?string $signature): bool
    {
        $authToken = $this->getAuthToken();
        if (empty($authToken) || empty($signature)) {
            return false;
        }

        ksort($postData);
        $data = $url;
        foreach ($postData as $key => $value) {
            $data .= $key . $value;
        }

        $expected = base64_encode(hash_hmac('sha1', $data, $authToken, true));
        return hash_equals($expected, $signature);
    }

    /**
     * Generate an RFC 7519 compliant Twilio Voice Access Token (JWT)
     * for WebRTC browser calling using the official Twilio Voice JavaScript SDK.
     */
    public function generateAccessToken(string $identity = 'agent', int $ttl = 3600): string
    {
        $accountSid = $this->getAccountSid();
        $apiKeySid = $this->getApiKeySid();
        $apiSecret = $this->getApiKeySecret();
        $twimlAppSid = $this->getTwimlAppSid();

        if (empty($accountSid) || empty($apiKeySid) || empty($apiSecret) || empty($twimlAppSid)) {
            throw new \RuntimeException('Twilio Voice credentials are not fully configured in Settings.');
        }

        $now = time();
        $payload = [
            'jti' => $apiKeySid . '-' . $now . '-' . bin2hex(random_bytes(4)),
            'iss' => $apiKeySid,
            'sub' => $accountSid,
            'exp' => $now + $ttl,
            'nbf' => $now,
            'grants' => [
                'identity' => $identity,
                'voice' => [
                    'incoming' => [
                        'allow' => true,
                    ],
                    'outgoing' => [
                        'application_sid' => $twimlAppSid,
                    ],
                ],
            ],
        ];

        // Twilio requires cty header 'twilio-fpa;v=1'
        $header = [
            'typ' => 'JWT',
            'alg' => 'HS256',
            'cty' => 'twilio-fpa;v=1',
        ];

        return JWT::encode($payload, $apiSecret, 'HS256', null, $header);
    }

    /**
     * Build TwiML response for outbound browser-to-PSTN call.
     */
    public function generateOutgoingTwiML(string $toNumber, ?string $callerId = null, ?string $statusCallbackUrl = null): string
    {
        $resolvedCallerId = $callerId ?: $this->getCallerId();
        $cleanNumber = preg_replace('/[^\d\+]/', '', $toNumber);

        if (!str_starts_with($cleanNumber, '+')) {
            $cleanNumber = (strlen($cleanNumber) === 10) ? '+1' . $cleanNumber : '+' . $cleanNumber;
        }

        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><Response></Response>');
        
        $dial = $xml->addChild('Dial');
        $dial->addAttribute('callerId', $resolvedCallerId);
        $dial->addAttribute('timeout', '35');
        $dial->addAttribute('answerOnBridge', 'true');

        if ($statusCallbackUrl) {
            $dial->addAttribute('action', $statusCallbackUrl);
            $dial->addAttribute('method', 'POST');
        }

        $dial->addChild('Number', $cleanNumber);

        return $xml->asXML();
    }

    /**
     * Auto-provision TwiML Application and API Key via Twilio REST API.
     */
    public function autoProvision(string $accountSid, string $authToken, ?string $voiceUrl = null): array
    {
        try {
            $baseUrl = "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}";
            $resolvedVoiceUrl = $voiceUrl ?: url('/dialer/voice/outgoing');
            if (str_contains($resolvedVoiceUrl, '127.0.0.1') || str_contains($resolvedVoiceUrl, 'localhost')) {
                $resolvedVoiceUrl = 'https://demo.twilio.com/welcome/voice/';
            }

            // 1. Get or create TwiML Application
            $appSid = null;
            $appsRes = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(10)
                ->get("{$baseUrl}/Applications.json", ['FriendlyName' => 'InstaReach Web Dialer']);

            if ($appsRes->successful() && !empty($appsRes->json('applications'))) {
                $appSid = $appsRes->json('applications')[0]['sid'] ?? null;
            }

            if (!$appSid) {
                $createAppRes = Http::withBasicAuth($accountSid, $authToken)
                    ->asForm()
                    ->timeout(10)
                    ->post("{$baseUrl}/Applications.json", [
                        'FriendlyName' => 'InstaReach Web Dialer',
                        'VoiceUrl' => $resolvedVoiceUrl,
                        'VoiceMethod' => 'POST',
                    ]);

                if ($createAppRes->successful()) {
                    $appSid = $createAppRes->json('sid');
                } else {
                    Log::warning('Twilio createApp failed: ' . $createAppRes->body());
                }
            }

            // 2. Create API Key
            $keySid = null;
            $keySecret = null;
            $keyRes = Http::withBasicAuth($accountSid, $authToken)
                ->asForm()
                ->timeout(10)
                ->post("{$baseUrl}/Keys.json", [
                    'FriendlyName' => 'InstaReach Dialer Key ' . date('Ymd_His'),
                ]);

            if ($keyRes->successful()) {
                $keySid = $keyRes->json('sid');
                $keySecret = $keyRes->json('secret');
            } else {
                Log::warning('Twilio createKey failed: ' . $keyRes->body());
            }

            return [
                'success' => (!empty($appSid) && !empty($keySid) && !empty($keySecret)),
                'twiml_app_sid' => $appSid,
                'api_key_sid' => $keySid,
                'api_key_secret' => $keySecret,
            ];
        } catch (\Throwable $e) {
            Log::error('Twilio autoProvision error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Send an SMS message via Twilio REST API.
     */
    public function sendSms(string $toNumber, string $message, ?string $fromNumber = null, ?int $actingUserId = null): array
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();
        $userId = $actingUserId ?? \Illuminate\Support\Facades\Auth::id() ?? \App\Models\User::first()?->id ?? 1;
        $actingUser = \App\Models\User::find($userId);
        $from = $fromNumber ?: $this->getCallerIdForUser($actingUser);

        if (empty($accountSid) || empty($authToken)) {
            return ['success' => false, 'error' => 'Twilio Account SID or Auth Token is not configured.'];
        }

        if (empty($from)) {
            return ['success' => false, 'error' => 'Twilio Caller ID is not configured for your account.'];
        }

        $cleanNumber = preg_replace('/[^\d+]/', '', $toNumber);
        if (!str_starts_with($cleanNumber, '+')) {
            $cleanNumber = (strlen($cleanNumber) === 10) ? '+1' . $cleanNumber : '+' . $cleanNumber;
        }

        $cleanDigits = preg_replace('/[^\d]/', '', $cleanNumber);
        $contact = \App\Models\Contact::where(function ($q) use ($userId) {
            $q->where('assigned_to', $userId)->orWhere('user_id', $userId);
        })->where(function ($q) use ($cleanDigits) {
            $q->where('phone', 'like', "%{$cleanDigits}%")
                ->orWhere('custom_variables->phone', 'like', "%{$cleanDigits}%");
        })->first();

        // US TCPA & DNC Safeguard: Check if contact has opted out
        if ($contact && ($contact->call_disposition === 'dnc' || ($contact->email && \App\Models\Suppression::isSuppressed($contact->user_id, $contact->email)))) {
            return ['success' => false, 'error' => 'Recipient has opted out or is marked as DNC (Do Not Call/Text).'];
        }

        // US TCPA Quiet Hours: No cold SMS outside 8:00 AM - 9:00 PM recipient local time
        if ($contact && !$contact->isWithinLocalBusinessHours(8, 21)) {
            return ['success' => false, 'error' => 'Recipient local time is currently outside legal TCPA calling/SMS hours (8:00 AM - 9:00 PM).'];
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->asForm()
                ->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json", [
                    'From' => $from,
                    'To' => $cleanNumber,
                    'Body' => $message,
                ]);

            if ($res->successful()) {
                $sid = $res->json('sid');
                $status = $res->json('status') ?? 'sent';

                try {
                    \App\Models\SmsMessage::create([
                        'user_id' => $userId,
                        'contact_id' => $contact?->id,
                        'twilio_message_sid' => $sid,
                        'from_number' => $from,
                        'to_number' => $cleanNumber,
                        'direction' => 'outbound',
                        'body' => $message,
                        'status' => $status,
                        'is_read' => true,
                    ]);
                } catch (\Throwable $logErr) {
                    Log::warning('SmsMessage record creation notice: ' . $logErr->getMessage());
                }

                return [
                    'success' => true,
                    'message_sid' => $sid,
                    'status' => $status,
                ];
            }

            return [
                'success' => false,
                'error' => $res->json('message') ?? 'Failed to send SMS via Twilio.',
            ];
        } catch (\Throwable $e) {
            Log::error('Twilio sendSms failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Trigger a direct outbound call via Twilio REST API (Cloud Outbound).
     */
    public function makeDirectCall(string $toNumber, ?string $voiceUrl = null): array
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();
        $callerId = $this->getCallerId();

        if (empty($accountSid) || empty($authToken) || empty($callerId)) {
            return [
                'success' => false,
                'error' => 'Twilio credentials or Caller ID missing in Settings.',
            ];
        }

        $cleanNumber = preg_replace('/[^\d\+]/', '', $toNumber);
        if (!str_starts_with($cleanNumber, '+')) {
            $cleanNumber = (strlen($cleanNumber) === 10) ? '+1' . $cleanNumber : '+' . $cleanNumber;
        }

        try {
            $postParams = [
                'From' => $callerId,
                'To' => $cleanNumber,
            ];

            if ($voiceUrl) {
                $postParams['Url'] = $voiceUrl;
            } else {
                // Direct TwiML: bridge to WebRTC agent softphone without looping or redialing
                $userId = \Illuminate\Support\Facades\Auth::id() ?? 1;
                $postParams['Twiml'] = '<Response><Dial answerOnBridge="true"><Client>agent_' . $userId . '</Client></Dial></Response>';
            }

            $res = Http::withBasicAuth($accountSid, $authToken)
                ->asForm()
                ->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Calls.json", $postParams);

            if ($res->successful()) {
                return [
                    'success' => true,
                    'call_sid' => $res->json('sid'),
                    'status' => $res->json('status'),
                ];
            }

            return [
                'success' => false,
                'error' => $res->json('message') ?? 'Failed to place call via Twilio.',
            ];
        } catch (\Throwable $e) {
            Log::error('Twilio makeDirectCall failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Get real-time status of a call by CallSid from Twilio REST API.
     */
    public function getCallStatus(string $callSid): array
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();

        if (empty($accountSid) || empty($authToken) || empty($callSid)) {
            return ['success' => false, 'error' => 'Missing account credentials or Call SID'];
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(5)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Calls/{$callSid}.json");

            if ($res->successful()) {
                $data = $res->json();
                return [
                    'success' => true,
                    'status' => $data['status'] ?? 'unknown', // queued, ringing, in-progress, completed, busy, no-answer, canceled, failed
                    'duration' => (int) ($data['duration'] ?? 0),
                    'from' => $data['from'] ?? null,
                    'to' => $data['to'] ?? null,
                ];
            }

            return ['success' => false, 'error' => $res->json('message') ?? 'Call not found'];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Terminate an active call via Twilio REST API.
     */
    public function endCall(string $callSid): array
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();

        if (empty($accountSid) || empty($authToken) || empty($callSid)) {
            return ['success' => false, 'error' => 'Missing account credentials or Call SID'];
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->asForm()
                ->timeout(5)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Calls/{$callSid}.json", [
                    'Status' => 'completed',
                ]);

            return ['success' => $res->successful()];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Verify Twilio Account credentials via REST API.
     */
    public function testConnection(?string $explicitSid = null, ?string $explicitToken = null): array
    {
        $accountSid = $explicitSid ?: $this->getAccountSid();
        $authToken = $explicitToken ?: $this->getAuthToken();

        if (empty($accountSid) || empty($authToken)) {
            return [
                'success' => false,
                'error' => 'Account SID and Auth Token must be provided.',
            ];
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(8)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}.json");

            if ($res->successful()) {
                $data = $res->json();
                return [
                    'success' => true,
                    'account_name' => $data['friendly_name'] ?? 'Twilio Account',
                    'status' => $data['status'] ?? 'active',
                ];
            }

            return [
                'success' => false,
                'error' => $res->json('message') ?? 'Invalid Twilio credentials or Account SID.',
            ];
        } catch (\Throwable $e) {
            Log::error('TwilioVoiceService testConnection failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Connection failed: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Process an incoming SMS message webhook from Twilio.
     */
    public function handleIncomingSms(array $payload): \App\Models\SmsMessage
    {
        $from = trim($payload['From'] ?? '');
        $to = trim($payload['To'] ?? '');
        $body = trim($payload['Body'] ?? '');
        $sid = $payload['MessageSid'] ?? null;

        $ownerUser = $this->resolveUserByTwilioNumber($to);
        $userId = $ownerUser?->id ?? \Illuminate\Support\Facades\Auth::id() ?? \App\Models\User::where('role', 'admin')->first()?->id ?? \App\Models\User::first()?->id ?? 1;
        $cleanDigits = preg_replace('/[^\d]/', '', $from);
        $normalizedBody = strtoupper(trim($body));
        $isOptOut = in_array($normalizedBody, ['STOP', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'STOPALL'], true);

        $contact = \App\Models\Contact::where(function ($q) use ($userId) {
            $q->where('assigned_to', $userId)->orWhere('user_id', $userId);
        })->where(function ($q) use ($cleanDigits) {
            $q->where('phone', 'like', "%{$cleanDigits}%")
                ->orWhere('custom_variables->phone', 'like', "%{$cleanDigits}%");
        })->first();

        if (!$contact && $cleanDigits) {
            $contact = \App\Models\Contact::where(function ($q) use ($cleanDigits) {
                $q->where('phone', 'like', "%{$cleanDigits}%")
                    ->orWhere('custom_variables->phone', 'like', "%{$cleanDigits}%");
            })->first();
        }

        // US TCPA Opt-Out Compliance: Auto-suppress contact if STOP reply received
        if ($isOptOut && $contact) {
            $contact->update([
                'call_disposition' => 'dnc',
                'lead_stage' => 'unsubscribed',
            ]);

            if (!empty($contact->email)) {
                \App\Models\Suppression::suppress($contact->user_id, $contact->email, 'SMS Opt-out (STOP)', 'sms');
            }

            $contact->campaignRecipients()
                ->whereIn('status', ['queued', 'in_progress'])
                ->update([
                    'status' => 'unsubscribed',
                    'stopped_reason' => 'Opted out via SMS (STOP)',
                ]);
        }

        $sms = \App\Models\SmsMessage::create([
            'user_id' => $userId,
            'contact_id' => $contact?->id,
            'twilio_message_sid' => $sid,
            'from_number' => $from,
            'to_number' => $to,
            'direction' => 'inbound',
            'body' => $body,
            'status' => 'received',
            'is_read' => false,
        ]);

        // Also record in CallLog for unified contact timeline
        try {
            \App\Models\CallLog::create([
                'user_id' => $userId,
                'performed_by_user_id' => $userId,
                'contact_id' => $contact?->id,
                'from_number' => $from,
                'to_number' => $to,
                'call_status' => 'completed',
                'duration_seconds' => 0,
                'disposition' => $isOptOut ? 'dnc' : 'interested',
                'notes' => $isOptOut ? '🛑 Inbound SMS STOP opt-out received' : '📩 Incoming SMS received: ' . $body,
                'started_at' => now(),
                'ended_at' => now(),
            ]);
        } catch (\Throwable $e) {}

        return $sms;
    }

    /**
     * Generate TwiML for incoming voice call (Rings WebRTC Client, with message fallback).
     */
    public function generateIncomingVoiceTwiML(?string $clientIdentity = 'agent', ?string $forwardNumber = null): string
    {
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><Response></Response>');

        $dial = $xml->addChild('Dial');
        $dial->addAttribute('timeout', '20');
        $dial->addAttribute('answerOnBridge', 'true');
        $dial->addChild('Client', $clientIdentity ?: 'agent');

        if ($forwardNumber) {
            $dial->addChild('Number', $forwardNumber);
        }

        $xml->addChild('Say', 'Thank you for calling. Please leave a short message or text this number and we will connect shortly.');
        $xml->addChild('Hangup');

        return $xml->asXML();
    }

    /**
     * Sync recent calls directly from Twilio REST API into local CallLog database.
     */
    public function syncRecentCallsFromTwilio(int $userId, int $limit = 25): int
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();

        if (empty($accountSid) || empty($authToken)) {
            return 0;
        }

        $syncingUser = \App\Models\User::find($userId);
        $userTwilioDigits = $this->normalizeDigits($this->getCallerIdForUser($syncingUser));
        if ($syncingUser && !$syncingUser->isAdmin() && empty($syncingUser->twilio_phone_number)) {
            return 0;
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(5)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Calls.json", [
                    'PageSize' => $limit,
                ]);

            if (!$res->successful()) {
                return 0;
            }

            $calls = $res->json('calls') ?? [];
            $syncedCount = 0;

            // Remove previously synced internal WebRTC client legs that had empty destination numbers
            \App\Models\CallLog::where('user_id', $userId)
                ->where(function ($q) {
                    $q->where('from_number', 'like', 'client:%')
                        ->orWhere(function ($sub) {
                            $sub->where(function ($e) {
                                $e->whereNull('to_number')->orWhere('to_number', '');
                            })->where('notes', 'like', '%Inbound Call:%');
                        });
                })
                ->delete();

            foreach ($calls as $call) {
                $sid = $call['sid'] ?? null;
                if (!$sid) continue;

                $duration = (int) ($call['duration'] ?? 0);
                $status = $call['status'] ?? 'completed';
                $from = trim((string) ($call['from'] ?? ''));
                $to = trim((string) ($call['to'] ?? ''));
                $direction = $call['direction'] ?? 'outbound-api';

                // Skip internal Twilio WebRTC browser-to-Twilio legs (not actual PSTN calls)
                if (str_starts_with($from, 'client:') || str_starts_with($to, 'client:') || $to === '') {
                    continue;
                }

                $twilioLegNumber = ($direction === 'inbound') ? $to : $from;
                $twilioLegDigits = $this->normalizeDigits($twilioLegNumber);
                $ownerUser = $this->resolveUserByTwilioNumber($twilioLegNumber);

                // Non-admins only sync calls on their own assigned Twilio number
                if ($syncingUser && !$syncingUser->isAdmin()) {
                    if ($twilioLegDigits !== $userTwilioDigits) {
                        continue;
                    }
                }

                $effectiveUserId = $ownerUser?->id ?? $userId;
                $counterpartyNumber = ($direction === 'inbound') ? $from : $to;
                $contact = \App\Models\Contact::findByPhoneNumber($effectiveUserId, $counterpartyNumber);

                $log = \App\Models\CallLog::where('twilio_call_sid', $sid)->first();

                if (!$log) {
                    $disp = ($duration > 0 || $status === 'completed') ? 'connected' : 'no_answer';
                    $notePrefix = ($direction === 'inbound') ? '📞 Inbound Call' : '📞 Outbound Call';

                    \App\Models\CallLog::create([
                        'user_id' => $effectiveUserId,
                        'performed_by_user_id' => $effectiveUserId,
                        'contact_id' => $contact?->id,
                        'twilio_call_sid' => $sid,
                        'from_number' => $from,
                        'to_number' => $to,
                        'call_status' => $status,
                        'duration_seconds' => $duration,
                        'disposition' => $disp,
                        'notes' => "{$notePrefix}: {$status} ({$duration}s)",
                        'started_at' => !empty($call['start_time']) ? \Carbon\Carbon::parse($call['start_time']) : now(),
                        'ended_at' => !empty($call['end_time']) ? \Carbon\Carbon::parse($call['end_time']) : now(),
                        'created_at' => !empty($call['date_created']) ? \Carbon\Carbon::parse($call['date_created']) : now(),
                    ]);
                    $syncedCount++;
                } else {
                    $log->update([
                        'contact_id' => $log->contact_id ?: $contact?->id,
                        'duration_seconds' => $duration ?: $log->duration_seconds,
                        'call_status' => $status ?: $log->call_status,
                    ]);
                }
            }

            return $syncedCount;
        } catch (\Throwable $e) {
            Log::warning('Twilio call sync notice: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Sync recent SMS messages directly from Twilio REST API into local SmsMessage database.
     */
    public function syncRecentSmsFromTwilio(int $userId, int $limit = 50): int
    {
        $accountSid = $this->getAccountSid();
        $authToken = $this->getAuthToken();

        if (empty($accountSid) || empty($authToken)) {
            return 0;
        }

        $syncingUser = \App\Models\User::find($userId);
        $userTwilioDigits = $this->normalizeDigits($this->getCallerIdForUser($syncingUser));
        if ($syncingUser && !$syncingUser->isAdmin() && empty($syncingUser->twilio_phone_number)) {
            return 0;
        }

        try {
            $res = Http::withBasicAuth($accountSid, $authToken)
                ->timeout(5)
                ->get("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json", [
                    'PageSize' => $limit,
                ]);

            if (!$res->successful()) {
                return 0;
            }

            $messages = $res->json('messages') ?? [];
            $syncedCount = 0;

            foreach ($messages as $msg) {
                $sid = $msg['sid'] ?? null;
                if (!$sid) continue;

                $from = $msg['from'] ?? '';
                $to = $msg['to'] ?? '';
                $body = $msg['body'] ?? '';
                $status = $msg['status'] ?? 'sent';
                $direction = str_contains($msg['direction'] ?? '', 'inbound') ? 'inbound' : 'outbound';

                $twilioLegNumber = ($direction === 'inbound') ? $to : $from;
                $twilioLegDigits = $this->normalizeDigits($twilioLegNumber);
                $ownerUser = $this->resolveUserByTwilioNumber($twilioLegNumber);

                if ($syncingUser && !$syncingUser->isAdmin()) {
                    if ($twilioLegDigits !== $userTwilioDigits) {
                        continue;
                    }
                }

                $effectiveUserId = $ownerUser?->id ?? $userId;
                $counterpartyNumber = ($direction === 'inbound') ? $from : $to;
                $cleanDigits = preg_replace('/[^\d]/', '', $counterpartyNumber);

                $contact = \App\Models\Contact::where(function ($q) use ($effectiveUserId) {
                    $q->where('assigned_to', $effectiveUserId)->orWhere('user_id', $effectiveUserId);
                })->where(function ($q) use ($cleanDigits) {
                    $q->where('phone', 'like', "%{$cleanDigits}%")
                        ->orWhere('custom_variables->phone', 'like', "%{$cleanDigits}%");
                })->first();

                $sms = \App\Models\SmsMessage::where('twilio_message_sid', $sid)->first();

                if (!$sms) {
                    \App\Models\SmsMessage::create([
                        'user_id' => $effectiveUserId,
                        'contact_id' => $contact?->id,
                        'twilio_message_sid' => $sid,
                        'from_number' => $from,
                        'to_number' => $to,
                        'direction' => $direction,
                        'body' => $body,
                        'status' => $status,
                        'is_read' => ($direction === 'outbound'),
                        'created_at' => !empty($msg['date_created']) ? \Carbon\Carbon::parse($msg['date_created']) : now(),
                        'updated_at' => !empty($msg['date_updated']) ? \Carbon\Carbon::parse($msg['date_updated']) : now(),
                    ]);
                    $syncedCount++;
                } else {
                    $sms->update(['status' => $status]);
                }
            }

            return $syncedCount;
        } catch (\Throwable $e) {
            Log::warning('Twilio SMS sync notice: ' . $e->getMessage());
            return 0;
        }
    }
}
