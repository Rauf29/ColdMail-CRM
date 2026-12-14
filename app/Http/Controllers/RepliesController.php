<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\EmailSend;
use App\Models\Mailbox;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\OutgoingMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RepliesController extends Controller
{
    public function index(Request $request)
    {
        $userId = Auth::id();
        $query = EmailMessage::with(['mailbox', 'contact'])
            ->whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('direction', 'incoming')
            ->latest('received_at');

        // Classification filter (default: human_reply)
        $classification = $request->get('filter', 'human_reply');
        if ($classification !== 'all') {
            $query->where('classification', $classification);
        }

        // Mailbox filter (specific mailbox or all)
        $selectedMailboxId = $request->get('mailbox_id', 'all');
        if ($selectedMailboxId && $selectedMailboxId !== 'all') {
            $query->where('mailbox_id', $selectedMailboxId);
        }

        // Read/Unread status filter
        $readStatus = $request->get('status', 'all');
        if ($readStatus === 'unread') {
            $query->where('is_read', false);
        } elseif ($readStatus === 'read') {
            $query->where('is_read', true);
        }

        $messages = $query->paginate(20)->withQueryString();

        // Connected mailboxes for filter selector
        $mailboxes = Mailbox::where('user_id', $userId)->orderBy('email_address')->get();

        // Calculate unread count for human replies
        $unreadHumanCount = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('direction', 'incoming')
            ->where('classification', 'human_reply')
            ->where('is_read', false)
            ->count();

        // Mailbox unread count map
        $mailboxUnreadMap = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', $userId))
            ->where('direction', 'incoming')
            ->where('is_read', false)
            ->selectRaw('mailbox_id, count(*) as count')
            ->groupBy('mailbox_id')
            ->pluck('count', 'mailbox_id')
            ->all();

        return view('replies.index', compact(
            'messages',
            'mailboxes',
            'selectedMailboxId',
            'classification',
            'readStatus',
            'unreadHumanCount',
            'mailboxUnreadMap'
        ));
    }

    public function toggleRead(EmailMessage $emailMessage)
    {
        abort_unless($emailMessage->mailbox && $emailMessage->mailbox->user_id === Auth::id(), 403);

        $isRead = $emailMessage->toggleRead();
        $label = $isRead ? 'read' : 'unread';

        return back()->with('status', "Message marked as {$label}.");
    }

    public function markAllRead(Request $request)
    {
        $query = EmailMessage::whereHas('mailbox', fn ($q) => $q->where('user_id', Auth::id()))
            ->where('direction', 'incoming')
            ->where('is_read', false);

        if ($request->filled('mailbox_id') && $request->mailbox_id !== 'all') {
            $query->where('mailbox_id', $request->mailbox_id);
        }

        $updated = $query->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return back()->with('status', "{$updated} responses marked as read.");
    }

    public function reply(Request $request, EmailMessage $emailMessage, MailboxProviderInterface $mailProvider)
    {
        abort_unless($emailMessage->mailbox && $emailMessage->mailbox->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'reply_body' => ['required', 'string', 'max:10000'],
        ]);

        $mailbox = $emailMessage->mailbox;
        $subject = $emailMessage->subject ?: '(No Subject)';
        if (!str_starts_with(strtolower($subject), 're:')) {
            $subject = 'Re: ' . $subject;
        }

        $body = $validated['reply_body'];
        if (!empty($mailbox->signature)) {
            $body .= "\n\n" . $mailbox->signature;
        }

        $rfcId = EmailSend::generateRfcMessageId();
        $outgoing = new OutgoingMessage(
            toEmail: $emailMessage->from_email,
            toName: $emailMessage->from_name ?: $emailMessage->from_email,
            subject: $subject,
            bodyHtml: nl2br(e($body)),
            rfcMessageId: $rfcId,
            inReplyTo: $emailMessage->rfc_message_id,
            references: $emailMessage->rfc_message_id,
            threadId: $emailMessage->thread_id
        );

        $result = $mailProvider->send($mailbox, $outgoing);

        if (!$result->success) {
            return back()->with('error', 'Failed to send reply: ' . ($result->errorMessage ?? 'Unknown error'));
        }

        EmailMessage::create([
            'mailbox_id' => $mailbox->id,
            'contact_id' => $emailMessage->contact_id,
            'provider_message_id' => $result->providerMessageId ?? $rfcId,
            'thread_id' => $result->threadId ?? $emailMessage->thread_id,
            'rfc_message_id' => $rfcId,
            'in_reply_to' => $emailMessage->rfc_message_id,
            'direction' => 'outgoing',
            'classification' => 'other',
            'is_read' => true,
            'from_email' => $mailbox->email_address,
            'from_name' => $mailbox->from_name,
            'to_email' => $emailMessage->from_email,
            'subject' => $subject,
            'body_snippet' => mb_substr($validated['reply_body'], 0, 300),
            'received_at' => now(),
        ]);

        $emailMessage->markAsRead();

        return back()->with('status', "Reply sent directly to {$emailMessage->from_email} via {$mailbox->email_address}!");
    }

    public function updateLeadStage(Request $request, EmailMessage $emailMessage)
    {
        abort_unless($emailMessage->mailbox && $emailMessage->mailbox->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'lead_status' => ['required', 'in:new,in_progress,replied,interested,not_interested,converted,bounced,unsubscribed'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contact = $emailMessage->contact;
        if (!$contact) {
            $contact = Contact::firstOrCreate(
                ['user_id' => Auth::id(), 'email' => strtolower(trim($emailMessage->from_email))],
                ['first_name' => $emailMessage->from_name, 'validation_status' => 'valid']
            );
            $emailMessage->update(['contact_id' => $contact->id]);
        }

        $contact->update([
            'lead_status' => $validated['lead_status'],
            'notes' => $validated['notes'] ?? $contact->notes,
        ]);

        return back()->with('status', "Lead stage updated to '" . ucfirst(str_replace('_', ' ', $validated['lead_status'])) . "'.");
    }
}
