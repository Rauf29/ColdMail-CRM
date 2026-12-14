<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Services\Calling\TwilioVoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DialerController extends Controller
{
    public function __construct(
        protected TwilioVoiceService $twilioService
    ) {}

    /**
     * Display the Power Dialer Agent Studio.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $listId = $request->input('list_id');
        $contactId = $request->input('contact_id');
        $queueFilter = $request->input('queue_filter', 'all');
        $agentFilter = ($user->isAdmin() && $request->filled('agent_id')) ? (int) $request->input('agent_id') : null;

        // Contact lists accessible to this user
        $lists = ContactList::when(!$user->isAdmin(), function ($q) use ($user) {
            $q->whereHas('contacts', fn ($cq) => $cq->visibleTo($user))
                ->orWhere(function ($sub) use ($user) {
                    $sub->where('user_id', $user->id)->doesntHave('contacts');
                });
        })
            ->withCount(['contacts' => function ($cq) use ($user) {
                if (!$user->isAdmin()) {
                    $cq->visibleTo($user);
                }
            }])
            ->orderBy('name')
            ->get();

        // Build query for callable contacts (has phone number)
        $query = Contact::visibleTo($user, $agentFilter)
            ->where(function ($q) {
                $q->whereNotNull('phone')
                    ->orWhereNotNull('custom_variables->phone')
                    ->orWhereNotNull('custom_variables->phone_number')
                    ->orWhereNotNull('custom_variables->Phone');
            })
            ->where('lead_status', '!=', 'unsubscribed');

        if (!empty($listId)) {
            $query->whereHas('lists', function ($q) use ($listId) {
                $q->where('contact_lists.id', $listId);
            });
        }

        // Lazily backfill missing timezones for existing callable contacts from their address/state/phone
        $missingTzContacts = (clone $query)
            ->where(function ($q) {
                $q->whereNull('timezone')->orWhere('timezone', '');
            })
            ->limit(250)
            ->get();

        foreach ($missingTzContacts as $c) {
            $inferred = Contact::inferTimezone(null, $c->custom_variables ?? [], $c->website, $c->phone);
            if ($inferred) {
                $c->update(['timezone' => $inferred]);
            }
        }

        // Compute batch queue metrics for this list
        $baseQuery = clone $query;
        $totalCallableCount = (clone $baseQuery)->count();
        $uncalledCount = (clone $baseQuery)->whereNull('last_called_at')->where(function ($q) {
            $q->whereNull('call_disposition')->orWhere('call_disposition', '!=', 'skipped');
        })->count();
        $skippedCount = (clone $baseQuery)->where('call_disposition', 'skipped')->count();
        $calledCount = (clone $baseQuery)->whereNotNull('last_called_at')->where('call_disposition', '!=', 'skipped')->count();

        $activeBusinessTzs = Contact::activeBusinessHourTimezones(8, 17);
        $bizHoursCount = (clone $baseQuery)->whereIn('timezone', $activeBusinessTzs)->count();
        $interestedCount = (clone $baseQuery)->where('call_disposition', 'interested')->count();
        $callbackCount = (clone $baseQuery)->where('call_disposition', 'callback')->count();

        // Apply queue filter
        $this->applyQueueFilter($query, $queueFilter, $activeBusinessTzs);

        $totalInFilteredQueue = (clone $query)->count();

        // Select active contact
        if ($contactId) {
            $activeContact = Contact::visibleTo($user)->find($contactId);
        } else {
            // Pick next contact in filtered queue
            $activeContact = (clone $query)
                ->where(function ($q) {
                    $q->whereNull('last_called_at')
                        ->orWhere('last_called_at', '<', now()->startOfDay());
                })
                ->orderBy('last_called_at', 'asc')
                ->orderBy('id', 'asc')
                ->first() ?: (clone $query)->orderBy('id', 'asc')->first();
        }

        // Lead sequence navigation within the filtered queue
        $prevContact = null;
        $nextContact = null;
        $currentQueuePosition = 1;

        if ($activeContact) {
            $prevContact = (clone $query)->where('id', '<', $activeContact->id)->orderBy('id', 'desc')->first();
            $nextContact = (clone $query)->where('id', '>', $activeContact->id)->orderBy('id', 'asc')->first();
            $currentQueuePosition = (clone $query)->where('id', '<=', $activeContact->id)->count();
        }

        // Get past call history & email campaign context for this contact
        $activeContact?->loadMissing('campaignRecipients.campaign');
        $pastCalls = $activeContact ? $activeContact->callLogs()->with('performedBy')->take(5)->get() : collect();

        // Today's Telemetry (scoped to the logged-in caller)
        $todayCalls = CallLog::forUser($user->id)->today()->get();
        $todayMetrics = [
            'total_calls' => $todayCalls->count(),
            'connected' => $todayCalls->whereIn('call_status', ['in-progress', 'completed'])->count(),
            'total_talk_time_minutes' => round($todayCalls->sum('duration_seconds') / 60, 1),
            'interested_leads' => $todayCalls->where('disposition', 'interested')->count(),
        ];

        // Audit and competitor intelligence for active lead
        $audit = $activeContact?->latestWebsiteAudit;
        $competitor = $activeContact?->latestCompetitorAnalysis;

        // Check Twilio configuration & user number assignment status
        $callerId = $this->twilioService->getCallerIdForUser($user);
        $isTwilioReady = $this->twilioService->isConfigured() && !empty($callerId);
        $agents = $user->isAdmin() ? \App\Models\User::orderBy('name')->get() : collect();

        return view('dialer.index', [
            'activeContact' => $activeContact,
            'prevContact' => $prevContact,
            'nextContact' => $nextContact,
            'currentQueuePosition' => $currentQueuePosition,
            'totalInFilteredQueue' => $totalInFilteredQueue,
            'pastCalls' => $pastCalls,
            'lists' => $lists,
            'selectedListId' => $listId,
            'agents' => $agents,
            'selectedAgentId' => $agentFilter,
            'queueFilter' => $queueFilter,
            'totalCallableCount' => $totalCallableCount,
            'uncalledCount' => $uncalledCount,
            'skippedCount' => $skippedCount,
            'calledCount' => $calledCount,
            'bizHoursCount' => $bizHoursCount,
            'interestedCount' => $interestedCount,
            'callbackCount' => $callbackCount,
            'todayMetrics' => $todayMetrics,
            'audit' => $audit,
            'competitor' => $competitor,
            'isTwilioReady' => $isTwilioReady,
            'callerId' => $callerId,
        ]);
    }

    /**
     * Generate Twilio Voice WebRTC Access Token for browser softphone.
     */
    public function getToken(Request $request)
    {
        $user = Auth::user();

        if (!$this->twilioService->isConfigured()) {
            return response()->json([
                'success' => false,
                'error' => 'Twilio credentials not configured. Please add your Twilio Account SID, API Key and TwiML App SID in Dialer Settings.',
            ], 422);
        }

        $callerId = $this->twilioService->getCallerIdForUser($user);
        if (!$user->isAdmin() && empty($callerId)) {
            return response()->json([
                'success' => false,
                'error' => 'Your Twilio calling number is not assigned yet. Please contact your Admin to assign a number.',
            ], 422);
        }

        try {
            $identity = 'agent_' . $user->id;
            $token = $this->twilioService->generateAccessToken($identity, 3600);

            return response()->json([
                'success' => true,
                'token' => $token,
                'caller_id' => $callerId,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * TwiML Outgoing Webhook called by Twilio when browser initiates an outbound call.
     */
    public function outgoingVoice(Request $request)
    {
        $toNumber = $request->input('To') ?: $request->input('phone');
        $callSid = $request->input('CallSid');
        $fromClient = (string) $request->input('From', '');

        $callerUser = null;
        if (preg_match('/agent_(\d+)/', $fromClient, $matches)) {
            $callerUser = \App\Models\User::find((int) $matches[1]);
        }
        $callerUser = $callerUser ?? Auth::user();
        $callerId = $this->twilioService->getCallerIdForUser($callerUser);

        if ($callerUser && !$callerUser->isAdmin() && empty($callerId)) {
            $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><Response></Response>');
            $xml->addChild('Say', 'Your Twilio calling number is not assigned yet. Please contact your administrator.');
            return response($xml->asXML(), 403)->header('Content-Type', 'text/xml');
        }

        if (empty($toNumber)) {
            $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><Response></Response>');
            $xml->addChild('Say', 'Error: No phone number specified for outbound call.');
            return response($xml->asXML(), 400)->header('Content-Type', 'text/xml');
        }

        // Try to match recipient contact (scoped to caller first, then global fallback)
        $contact = Contact::findByPhoneNumber($callerUser?->id, $toNumber)
            ?? Contact::findByPhoneNumber(null, $toNumber);

        // Create or track CallLog record under the actual caller so their dashboard KPI counts it
        if ($callSid) {
            CallLog::updateOrCreate(
                ['twilio_call_sid' => $callSid],
                [
                    'user_id' => $callerUser?->id ?? $contact?->user_id ?? 1,
                    'performed_by_user_id' => $callerUser?->id,
                    'contact_id' => $contact?->id,
                    'from_number' => $callerId,
                    'to_number' => $toNumber,
                    'call_status' => 'initiated',
                    'started_at' => now(),
                ]
            );
        }

        $callbackUrl = route('dialer.call-status');
        $twiml = $this->twilioService->generateOutgoingTwiML($toNumber, $callerId, $callbackUrl);

        return response($twiml, 200)->header('Content-Type', 'text/xml');
    }

    /**
     * Webhook for call completion and duration telemetry.
     */
    public function callStatus(Request $request)
    {
        $callSid = $request->input('CallSid') ?: $request->input('DialCallSid');
        $status = $request->input('DialCallStatus') ?: $request->input('CallStatus');
        $duration = (int) $request->input('DialCallDuration', $request->input('CallDuration', 0));

        if ($callSid) {
            $log = CallLog::where('twilio_call_sid', $callSid)->first();
            if ($log) {
                $log->update([
                    'call_status' => $status ?: $log->call_status,
                    'duration_seconds' => $duration ?: $log->duration_seconds,
                    'ended_at' => now(),
                ]);
            }
        }

        return response('<Response/>', 200)->header('Content-Type', 'text/xml');
    }

    /**
     * Webhook for incoming voice calls (rings browser softphone or fallback).
     */
    public function incomingVoice(Request $request)
    {
        $fromNumber = $request->input('From', 'Anonymous');
        $toNumber = $request->input('To', '');
        $callSid = $request->input('CallSid');

        $ownerUser = $this->twilioService->resolveUserByTwilioNumber($toNumber);
        $contact = Contact::findByPhoneNumber($ownerUser?->id, $fromNumber)
            ?? Contact::findByPhoneNumber(null, $fromNumber);

        $userId = $ownerUser?->id ?? $contact?->assigned_to ?? $contact?->user_id ?? 1;
        $clientIdentity = 'agent_' . $userId;

        if ($callSid) {
            CallLog::updateOrCreate(
                ['twilio_call_sid' => $callSid],
                [
                    'user_id' => $userId,
                    'performed_by_user_id' => $userId,
                    'contact_id' => $contact?->id,
                    'from_number' => $fromNumber,
                    'to_number' => $toNumber ?: ($this->twilioService->getCallerId() ?: 'Virtual'),
                    'call_status' => 'ringing',
                    'disposition' => 'callback',
                    'notes' => '📞 Incoming call from ' . $fromNumber,
                    'started_at' => now(),
                ]
            );
        }

        $twiml = $this->twilioService->generateIncomingVoiceTwiML($clientIdentity, null);

        return response($twiml, 200)->header('Content-Type', 'text/xml');
    }

    /**
     * Save call disposition, notes, and callback scheduler.
     */
    public function saveDisposition(Request $request, Contact $contact)
    {
        abort_unless($contact->isAccessibleBy(Auth::user()), 403);

        $validated = $request->validate([
            'disposition' => 'required|string|in:interested,gatekeeper,left_voicemail,no_answer,not_interested,callback,dnc,skipped',
            'notes' => 'nullable|string|max:2000',
            'callback_at' => 'nullable|date',
            'duration_seconds' => 'nullable|integer',
            'twilio_call_sid' => 'nullable|string',
            'send_sms' => 'nullable|boolean',
            'sms_body' => 'nullable|string|max:1000',
        ]);

        $user = Auth::user();
        $fromNumber = $this->twilioService->getCallerIdForUser($user);

        // Optional SMS Dispatch
        $smsSent = false;
        $smsError = null;
        if ($request->boolean('send_sms') && !empty($validated['sms_body'])) {
            $targetPhone = $contact->display_phone ?: $contact->e164_phone;
            if ($targetPhone) {
                $smsRes = $this->twilioService->sendSms($targetPhone, $validated['sms_body'], $fromNumber, $user->id);
                if ($smsRes['success']) {
                    $smsSent = true;
                    $validated['notes'] = trim(($validated['notes'] ?? '') . "\n[Follow-up SMS sent: " . $validated['sms_body'] . ']');
                } else {
                    $smsError = $smsRes['error'] ?? 'SMS sending failed';
                }
            }
        }

        // Find or create CallLog
        $callLog = null;
        if (!empty($validated['twilio_call_sid'])) {
            $callLog = CallLog::where('twilio_call_sid', $validated['twilio_call_sid'])->first();
        }

        if (!$callLog) {
            $callLog = CallLog::create([
                'user_id' => $user->id,
                'performed_by_user_id' => $user->id,
                'contact_id' => $contact->id,
                'from_number' => $fromNumber,
                'to_number' => $contact->display_phone ?: 'Unknown',
                'call_status' => 'completed',
                'duration_seconds' => $validated['duration_seconds'] ?? 0,
                'disposition' => $validated['disposition'],
                'notes' => $validated['notes'],
                'callback_at' => $validated['callback_at'] ?? null,
                'started_at' => now()->subSeconds($validated['duration_seconds'] ?? 0),
                'ended_at' => now(),
            ]);
        } else {
            $callLog->update([
                'user_id' => $user->id,
                'performed_by_user_id' => $user->id,
                'contact_id' => $contact->id,
                'to_number' => $contact->display_phone ?: $callLog->to_number,
                'disposition' => $validated['disposition'],
                'notes' => $validated['notes'],
                'callback_at' => $validated['callback_at'] ?? null,
                'duration_seconds' => max($callLog->duration_seconds, (int) ($validated['duration_seconds'] ?? 0)),
            ]);
        }

        // Update Contact disposition and timestamps
        $contact->update([
            'call_disposition' => $validated['disposition'],
            'last_called_at' => now(),
            'callback_scheduled_at' => $validated['callback_at'] ?? null,
            'lead_status' => match ($validated['disposition']) {
                'interested' => 'interested',
                'not_interested' => 'lost',
                'dnc' => 'unsubscribed',
                default => $contact->lead_status,
            },
        ]);

        // If DNC (Do Not Call), immediately suppress from email & call outreach
        if ($validated['disposition'] === 'dnc' && !empty($contact->email)) {
            Suppression::suppress($contact->user_id, $contact->email, 'unsubscribed', 'phone_call_dnc');
        }

        // Fetch Next Contact in Queue
        $listId = $request->input('list_id');
        $queueFilter = $request->input('queue_filter', 'all');

        $nextQuery = Contact::visibleTo($user)
            ->where('id', '!=', $contact->id)
            ->where(function ($q) {
                $q->whereNotNull('phone')
                    ->orWhereNotNull('custom_variables->phone')
                    ->orWhereNotNull('custom_variables->phone_number')
                    ->orWhereNotNull('custom_variables->Phone');
            })
            ->where('lead_status', '!=', 'unsubscribed');

        if (!empty($listId)) {
            $nextQuery->whereHas('lists', function ($q) use ($listId) {
                $q->where('contact_lists.id', $listId);
            });
        }

        $this->applyQueueFilter($nextQuery, $queueFilter);

        $nextContact = (clone $nextQuery)->where('id', '>', $contact->id)->orderBy('id', 'asc')->first()
            ?: (clone $nextQuery)->orderBy('last_called_at', 'asc')->orderBy('id', 'asc')->first();

        return response()->json([
            'success' => true,
            'message' => 'Call disposition saved successfully.',
            'next_contact_id' => $nextContact?->id,
            'has_next' => $nextContact !== null,
        ]);
    }

    /**
     * Skip contact due to timezone mismatch or defer for daytime calling.
     */
    public function skipContact(Request $request, Contact $contact)
    {
        $user = Auth::user();
        abort_unless($contact->isAccessibleBy($user), 403);

        $reason = $request->input('reason', 'Timezone Mismatch / Call Later');

        // Mark disposition as skipped without updating last_called_at so it remains clearly identifiable
        $contact->update([
            'call_disposition' => 'skipped',
        ]);

        // Record a skipped call log entry for traceability
        CallLog::create([
            'user_id' => $user->id,
            'performed_by_user_id' => $user->id,
            'contact_id' => $contact->id,
            'from_number' => $this->twilioService->getCallerIdForUser($user) ?: 'Twilio Virtual',
            'to_number' => $contact->display_phone ?: 'Unknown',
            'call_status' => 'canceled',
            'duration_seconds' => 0,
            'disposition' => 'skipped',
            'notes' => 'Skipped in queue: ' . $reason,
            'started_at' => now(),
            'ended_at' => now(),
        ]);

        // Find next contact in queue
        $listId = $request->input('list_id');
        $queueFilter = $request->input('queue_filter', 'all');

        $nextQuery = Contact::visibleTo($user)
            ->where('id', '!=', $contact->id)
            ->where(function ($q) {
                $q->whereNotNull('phone')
                    ->orWhereNotNull('custom_variables->phone')
                    ->orWhereNotNull('custom_variables->phone_number')
                    ->orWhereNotNull('custom_variables->Phone');
            })
            ->where('lead_status', '!=', 'unsubscribed');

        if (!empty($listId)) {
            $nextQuery->whereHas('lists', function ($q) use ($listId) {
                $q->where('contact_lists.id', $listId);
            });
        }

        $this->applyQueueFilter($nextQuery, $queueFilter);

        $nextContact = (clone $nextQuery)->where('id', '>', $contact->id)->orderBy('id', 'asc')->first()
            ?: $nextQuery->orderBy('id', 'asc')->first();

        if (!$request->wantsJson() && !$request->expectsJson() && !$request->ajax() && !$request->isJson() && !str_contains($request->header('Accept', ''), 'json') && !str_contains($request->header('Content-Type', ''), 'json')) {
            return redirect()->route('dialer.index', array_filter([
                'contact_id' => $nextContact?->id,
                'list_id' => $listId,
                'queue_filter' => $queueFilter,
            ]))->with('status', 'Lead skipped. Loaded next lead in queue.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead skipped (saved to Call Later).',
            'next_contact_id' => $nextContact?->id,
            'has_next' => $nextContact !== null,
        ]);
    }

    /**
     * Save disposition and notes for a manual or direct test call.
     */
    public function saveManualLog(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'disposition' => 'required|string',
            'notes' => 'nullable|string',
            'duration_seconds' => 'nullable|integer',
            'twilio_call_sid' => 'nullable|string',
        ]);

        $user = Auth::user();

        // 1. If twilio_call_sid was passed, try to find existing call log and update it
        $log = null;
        if (!empty($validated['twilio_call_sid'])) {
            $log = CallLog::where('user_id', $user->id)
                ->where('twilio_call_sid', $validated['twilio_call_sid'])
                ->first();
        }

        // 2. Fallback: if no SID match, check if there is a recent call log to the same phone within the last 10 minutes
        if (!$log) {
            $cleanDigits = preg_replace('/[^\d]/', '', $validated['phone']);
            $log = CallLog::where('user_id', $user->id)
                ->where(function ($q) use ($validated, $cleanDigits) {
                    $q->where('to_number', $validated['phone']);
                    if (!empty($cleanDigits)) {
                        $q->orWhere('to_number', 'like', "%{$cleanDigits}%");
                    }
                })
                ->where('created_at', '>=', now()->subMinutes(10))
                ->latest()
                ->first();
        }

        if ($log) {
            $log->update([
                'disposition' => $validated['disposition'],
                'notes' => $validated['notes'] ?: $log->notes,
                'duration_seconds' => max($log->duration_seconds, (int) ($validated['duration_seconds'] ?? 0)),
                'twilio_call_sid' => $validated['twilio_call_sid'] ?: $log->twilio_call_sid,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Call log disposition updated successfully.',
                'log_id' => $log->id,
            ]);
        }

        $log = CallLog::create([
            'user_id' => $user->id,
            'performed_by_user_id' => $user->id,
            'contact_id' => null,
            'twilio_call_sid' => $validated['twilio_call_sid'] ?? null,
            'from_number' => $this->twilioService->getCallerIdForUser($user) ?: 'Twilio Virtual',
            'to_number' => $validated['phone'],
            'call_status' => 'completed',
            'duration_seconds' => $validated['duration_seconds'] ?? 0,
            'disposition' => $validated['disposition'],
            'notes' => $validated['notes'],
            'started_at' => now()->subSeconds($validated['duration_seconds'] ?? 0),
            'ended_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Manual call log saved successfully.',
            'log_id' => $log->id,
        ]);
    }

    /**
     * Apply dialer queue filter consistently across index, saveDisposition, and skipContact.
     */
    protected function applyQueueFilter($query, string $queueFilter, ?array $activeBusinessTzs = null): void
    {
        if ($queueFilter === 'uncalled') {
            $query->whereNull('last_called_at')->where(function ($q) {
                $q->whereNull('call_disposition')->orWhere('call_disposition', '!=', 'skipped');
            });
        } elseif ($queueFilter === 'biz_hours') {
            $activeBusinessTzs = $activeBusinessTzs ?? Contact::activeBusinessHourTimezones(8, 17);
            $query->whereIn('timezone', $activeBusinessTzs);
        } elseif ($queueFilter === 'interested') {
            $query->where('call_disposition', 'interested');
        } elseif ($queueFilter === 'callback') {
            $query->where('call_disposition', 'callback');
        } elseif ($queueFilter === 'skipped') {
            $query->where('call_disposition', 'skipped');
        } elseif ($queueFilter === 'called') {
            $query->whereNotNull('last_called_at')->where('call_disposition', '!=', 'skipped');
        }
    }

    /**
     * View Call History logs with Daily Date, Batch/List, Disposition, and Note/Lead Search filters.
     */
    public function logs(Request $request)
    {
        $user = Auth::user();
        $userTz = $user->timezone ?: config('app.timezone', 'Asia/Dhaka');
        $disposition = $request->input('disposition');
        $listId = $request->input('list_id');
        $search = trim((string) $request->input('search', ''));
        $dateFilter = $request->input('date_filter', 'all');
        $selectedDate = $request->input('date');
        $notesOnly = $request->boolean('notes_only');

        if (!empty($selectedDate)) {
            $dateFilter = 'custom';
        } elseif ($dateFilter === 'custom') {
            $selectedDate = now()->timezone($userTz)->toDateString();
        }

        $agentFilter = ($user->isAdmin() && $request->filled('agent_id')) ? (int) $request->input('agent_id') : null;

        // Automatically sync recent calls from Twilio REST API
        if ($this->twilioService->isConfigured()) {
            $this->twilioService->syncRecentCallsFromTwilio($user->id, 25);
        }

        $lists = ContactList::when(!$user->isAdmin(), function ($q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhereHas('contacts', function ($cq) use ($user) {
                    $cq->where('assigned_to', $user->id)->orWhere('contacts.user_id', $user->id);
                });
        })->orderBy('name')->get();

        $query = CallLog::when($user->isAdmin(), function ($q) use ($agentFilter) {
            if ($agentFilter) {
                $q->forUser($agentFilter);
            }
        }, function ($q) use ($user) {
            $q->forUser($user->id);
        })
            ->with(['contact.lists', 'performedBy', 'user'])
            ->latest();

        if ($dateFilter === 'today') {
            $selectedDate = now()->timezone($userTz)->toDateString();
            $startUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->startOfDay()->utc();
            $endUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->endOfDay()->utc();
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        } elseif ($dateFilter === 'yesterday') {
            $selectedDate = now()->timezone($userTz)->subDay()->toDateString();
            $startUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->startOfDay()->utc();
            $endUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->endOfDay()->utc();
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        } elseif ($dateFilter === 'last_7_days') {
            $startUtc = now()->timezone($userTz)->subDays(6)->startOfDay()->utc();
            $query->where('created_at', '>=', $startUtc);
        } elseif ($dateFilter === 'custom' && !empty($selectedDate)) {
            $startUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->startOfDay()->utc();
            $endUtc = \Carbon\Carbon::parse($selectedDate, $userTz)->endOfDay()->utc();
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        if ($disposition) {
            $query->where('disposition', $disposition);
        }

        if ($listId) {
            $query->whereHas('contact.lists', function ($q) use ($listId) {
                $q->where('contact_lists.id', $listId);
            });
        }

        if ($notesOnly) {
            $query->whereNotNull('notes')
                ->where('notes', '!=', '')
                ->where('notes', 'not like', '📞 Outbound Call:%')
                ->where('notes', 'not like', '📞 Inbound Call:%');
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('notes', 'like', "%{$search}%")
                    ->orWhere('to_number', 'like', "%{$search}%")
                    ->orWhereHas('contact', function ($cq) use ($search) {
                        $cq->where('company', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
            });
        }

        $statsQuery = clone $query;
        $dailyStats = [
            'total_calls' => (clone $statsQuery)->count(),
            'connected' => (clone $statsQuery)->where(function ($q) {
                $q->where('duration_seconds', '>', 0)
                    ->orWhereIn('disposition', ['connected', 'interested', 'callback']);
            })->count(),
            'interested_or_callback' => (clone $statsQuery)->whereIn('disposition', ['interested', 'callback'])->count(),
            'with_notes' => (clone $statsQuery)->whereNotNull('notes')
                ->where('notes', '!=', '')
                ->where('notes', 'not like', '📞 Outbound Call:%')
                ->where('notes', 'not like', '📞 Inbound Call:%')
                ->count(),
        ];

        $logs = $query->paginate(25)->withQueryString();

        $agents = $user->isAdmin() ? \App\Models\User::orderBy('name')->get() : collect();

        return view('dialer.logs', [
            'logs' => $logs,
            'lists' => $lists,
            'agents' => $agents,
            'selectedAgentId' => $agentFilter,
            'selectedDisposition' => $disposition,
            'selectedListId' => $listId,
            'search' => $search,
            'dateFilter' => $dateFilter,
            'selectedDate' => $selectedDate,
            'notesOnly' => $notesOnly,
            'dailyStats' => $dailyStats,
            'userTz' => $userTz,
        ]);
    }

    /**
     * Explicit trigger to sync call history from Twilio.
     */
    public function syncLogs()
    {
        $user = Auth::user();
        $synced = $this->twilioService->syncRecentCallsFromTwilio($user->id, 50);

        return redirect()->route('dialer.logs')->with('status', "Twilio sync complete! Processed {$synced} new call records.");
    }

    /**
     * Update Twilio Dialer Credentials in Settings.
     */
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'twilio_account_sid' => 'required|string',
            'twilio_auth_token' => 'required|string',
            'twilio_api_key_sid' => 'nullable|string',
            'twilio_api_key_secret' => 'nullable|string',
            'twilio_twiml_app_sid' => 'nullable|string',
            'twilio_caller_id' => 'required|string',
        ]);

        $accountSid = trim($validated['twilio_account_sid']);
        $authToken = trim($validated['twilio_auth_token']);
        $apiKeySid = trim($validated['twilio_api_key_sid'] ?? '');
        $apiKeySecret = trim($validated['twilio_api_key_secret'] ?? '');
        $twimlAppSid = trim($validated['twilio_twiml_app_sid'] ?? '');
        $callerId = trim($validated['twilio_caller_id']);

        // Auto-provision missing TwiML App or API Key via Twilio REST API
        if (empty($apiKeySid) || empty($apiKeySecret) || empty($twimlAppSid)) {
            $provisioned = $this->twilioService->autoProvision($accountSid, $authToken);
            if ($provisioned['success']) {
                $apiKeySid = $apiKeySid ?: $provisioned['api_key_sid'];
                $apiKeySecret = $apiKeySecret ?: $provisioned['api_key_secret'];
                $twimlAppSid = $twimlAppSid ?: $provisioned['twiml_app_sid'];
            }
        }

        SystemSetting::set('twilio_account_sid', $accountSid);
        SystemSetting::set('twilio_auth_token', $authToken);
        SystemSetting::set('twilio_api_key_sid', $apiKeySid);
        SystemSetting::set('twilio_api_key_secret', $apiKeySecret);
        SystemSetting::set('twilio_twiml_app_sid', $twimlAppSid);
        SystemSetting::set('twilio_caller_id', $callerId);

        return back()->with('status', 'Twilio Voice credentials saved and configured successfully!');
    }

    /**
     * Auto-provision API Key & TwiML App via AJAX.
     */
    public function autoProvision(Request $request)
    {
        $accountSid = trim((string) $request->input('account_sid', $this->twilioService->getAccountSid()));
        $authToken = trim((string) $request->input('auth_token', $this->twilioService->getAuthToken()));

        if (empty($accountSid) || empty($authToken)) {
            return response()->json([
                'success' => false,
                'error' => 'Please enter Account SID and Auth Token first.',
            ], 422);
        }

        $res = $this->twilioService->autoProvision($accountSid, $authToken);
        return response()->json($res);
    }

    /**
     * Test Twilio Connection via REST API.
     */
    public function testConnection(Request $request)
    {
        $accountSid = trim((string) $request->input('account_sid', ''));
        $authToken = trim((string) $request->input('auth_token', ''));

        $res = $this->twilioService->testConnection($accountSid ?: null, $authToken ?: null);
        return response()->json($res);
    }

    /**
     * Direct Outbound Call via Twilio REST API.
     */
    public function directCall(Request $request)
    {
        $toNumber = $request->input('phone');
        $user = Auth::user();
        $callerId = $this->twilioService->getCallerIdForUser($user);
        if (!$user->isAdmin() && empty($callerId)) {
            return response()->json([
                'success' => false,
                'error' => 'Your Twilio calling number is not assigned yet. Please contact your Admin to assign a number.',
            ], 422);
        }

        if (empty($toNumber)) {
            return response()->json(['success' => false, 'error' => 'Phone number is required.'], 422);
        }

        $res = $this->twilioService->makeDirectCall($toNumber);
        return response()->json($res);
    }

    /**
     * Send Quick SMS via Twilio.
     */
    public function sendQuickSms(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'message' => 'required|string|max:1000',
            'contact_id' => 'nullable|integer',
        ]);

        $user = Auth::user();
        $fromNumber = $this->twilioService->getCallerIdForUser($user);
        if (!$user->isAdmin() && empty($fromNumber)) {
            return response()->json([
                'success' => false,
                'error' => 'Your Twilio calling number is not assigned yet. Please contact your Admin to assign a number.',
            ], 422);
        }

        $res = $this->twilioService->sendSms($validated['phone'], $validated['message'], $fromNumber, $user->id);

        if ($res['success'] ?? false) {
            $contact = !empty($validated['contact_id'])
                ? Contact::visibleTo($user)->find($validated['contact_id'])
                : null;

            CallLog::create([
                'user_id' => $user->id,
                'performed_by_user_id' => $user->id,
                'contact_id' => $contact?->id,
                'from_number' => $fromNumber ?: 'Twilio Virtual',
                'to_number' => $contact?->display_phone ?: $validated['phone'],
                'call_status' => 'completed',
                'duration_seconds' => 0,
                'disposition' => 'callback',
                'notes' => 'Direct SMS sent: ' . $validated['message'],
                'started_at' => now(),
                'ended_at' => now(),
            ]);
        }

        return response()->json($res);
    }

    /**
     * Get real-time status of a live Twilio call.
     */
    public function getCallLiveStatus(string $callSid)
    {
        $user = Auth::user();
        if (!$user->isAdmin()) {
            $log = CallLog::where('twilio_call_sid', $callSid)->first();
            if ($log && (int) $log->user_id !== (int) $user->id && (int) $log->performed_by_user_id !== (int) $user->id) {
                return response()->json(['success' => false, 'error' => 'Unauthorized call access.'], 403);
            }
        }

        $res = $this->twilioService->getCallStatus($callSid);
        return response()->json($res);
    }

    /**
     * Terminate an in-progress Twilio call.
     */
    public function endLiveCall(Request $request)
    {
        $callSid = $request->input('call_sid');
        if (empty($callSid)) {
            return response()->json(['success' => false, 'error' => 'Call SID is required'], 422);
        }

        $user = Auth::user();
        if (!$user->isAdmin()) {
            $log = CallLog::where('twilio_call_sid', $callSid)->first();
            if ($log && (int) $log->user_id !== (int) $user->id && (int) $log->performed_by_user_id !== (int) $user->id) {
                return response()->json(['success' => false, 'error' => 'Unauthorized call access.'], 403);
            }
        }

        $res = $this->twilioService->endCall($callSid);
        return response()->json($res);
    }
}
