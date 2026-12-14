<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\SmsMessage;
use App\Services\Calling\TwilioVoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SmsInboxController extends Controller
{
    public function __construct(
        protected TwilioVoiceService $twilioService
    ) {}

    /**
     * Display SMS Inbox with Conversation Threads.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $userId = $user->id;
        $callerId = $this->twilioService->getCallerIdForUser($user);

        // Auto-sync latest messages from Twilio
        if ($this->twilioService->isConfigured()) {
            $this->twilioService->syncRecentSmsFromTwilio($userId, 50);
        }

        // Fetch all conversations grouped by prospect phone number
        $messages = SmsMessage::where('user_id', $userId)
            ->with('contact')
            ->orderBy('created_at', 'desc')
            ->get();

        $threads = [];
        foreach ($messages as $msg) {
            // Determine the counterparty (prospect) phone number
            $prospectPhone = ($msg->direction === 'inbound') ? $msg->from_number : $msg->to_number;
            $cleanPhone = preg_replace('/[^\d+]/', '', $prospectPhone);

            if (!isset($threads[$cleanPhone])) {
                $threads[$cleanPhone] = [
                    'phone' => $prospectPhone,
                    'clean_phone' => $cleanPhone,
                    'contact' => $msg->contact,
                    'last_message' => $msg->body,
                    'last_message_at' => $msg->created_at,
                    'direction' => $msg->direction,
                    'unread_count' => ($msg->direction === 'inbound' && !$msg->is_read) ? 1 : 0,
                    'total_count' => 1,
                ];
            } else {
                $threads[$cleanPhone]['total_count']++;
                if ($msg->direction === 'inbound' && !$msg->is_read) {
                    $threads[$cleanPhone]['unread_count']++;
                }
            }
        }

        $activePhone = $request->query('phone');
        if (!$activePhone && !empty($threads)) {
            $firstThread = reset($threads);
            $activePhone = $firstThread['clean_phone'];
        }

        $activeMessages = collect();
        $activeContact = null;
        if ($activePhone) {
            $cleanDigits = preg_replace('/[^\d]/', '', $activePhone);
            $activeMessages = SmsMessage::where('user_id', $userId)
                ->where(function ($q) use ($activePhone, $cleanDigits) {
                    $q->where('from_number', 'like', "%{$cleanDigits}%")
                        ->orWhere('to_number', 'like', "%{$cleanDigits}%");
                })
                ->orderBy('created_at', 'asc')
                ->get();

            // Mark unread inbound messages in this thread as read
            SmsMessage::where('user_id', $userId)
                ->where('direction', 'inbound')
                ->where('is_read', false)
                ->where('from_number', 'like', "%{$cleanDigits}%")
                ->update(['is_read' => true]);

            // Match active contact cleanly (handles formatted US phones like +1 (972) 412-0014)
            $activeContact = Contact::findByPhoneNumber($user->isAdmin() ? null : $userId, $activePhone);
        }

        $totalUnreadCount = SmsMessage::where('user_id', $userId)
            ->where('direction', 'inbound')
            ->where('is_read', false)
            ->count();

        return view('sms.index', compact('threads', 'activePhone', 'activeMessages', 'activeContact', 'totalUnreadCount', 'callerId'));
    }

    /**
     * Send Outbound Reply via Twilio.
     */
    public function sendReply(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string',
            'message' => 'required|string|max:1000',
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

        if ($res['success']) {
            return response()->json([
                'success' => true,
                'message' => 'Message sent successfully!',
            ]);
        }

        return response()->json([
            'success' => false,
            'error' => $res['error'] ?? 'Failed to send SMS.',
        ], 400);
    }

    /**
     * Twilio Webhook for Incoming SMS (Public).
     */
    public function webhookIncoming(Request $request)
    {
        $payload = $request->all();
        $this->twilioService->handleIncomingSms($payload);

        return response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200)
            ->header('Content-Type', 'text/xml');
    }
}
