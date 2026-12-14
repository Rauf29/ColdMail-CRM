<?php

namespace App\Services\Campaigns;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\EmailSend;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\OutgoingMessage;
use App\Services\Notifications\AlertService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CampaignSendingService
{
    public function __construct(
        protected MailboxProviderInterface $mailProvider,
        protected TemplateParserService $templateParser
    ) {}

    /**
     * Dispatch due emails for a mailbox respecting:
     * 1. Priority: Due Follow-ups first!
     * 2. Remaining slots: New Step 1 recipients.
     * 3. Daily limit cap.
     */
    public function processMailboxQueue(Mailbox $mailbox, int $maxBatchSize = 10): array
    {
        if (SystemSetting::isKillSwitchActive()) {
            return ['status' => 'aborted', 'reason' => 'Kill switch active'];
        }

        if (!$mailbox->isHealthy()) {
            return ['status' => 'skipped', 'reason' => "Mailbox status is {$mailbox->connection_status}"];
        }

        $lock = Cache::lock("mailbox_dispatch_{$mailbox->id}", 120);
        if (!$lock->get()) {
            return ['status' => 'locked', 'reason' => 'Mailbox dispatch already running in another process'];
        }

        try {
        $todayStats = $mailbox->todayStats();
        $totalSentToday = $todayStats->total_sent;
        $effectiveLimit = $mailbox->effective_daily_limit;
        $remainingQuota = max(0, $effectiveLimit - $totalSentToday);

        if ($remainingQuota <= 0) {
            return ['status' => 'limit_reached', 'sent' => 0];
        }

        $sentCount = 0;
        $batchLimit = min($remainingQuota, $maxBatchSize);

        $activeTimezones = Contact::activeBusinessHourTimezones(8, 17);
        $tzFilter = function ($q) use ($activeTimezones) {
            $q->whereNull('timezone')->orWhere('timezone', '');
            if (!empty($activeTimezones)) {
                $q->orWhereIn('timezone', $activeTimezones);
            }
        };

        // -------------------------------------------------------------
        // PRIORITY 1: Due Follow-ups for this specific locked mailbox
        // -------------------------------------------------------------
        CampaignRecipient::where('mailbox_id', $mailbox->id)
            ->where('status', 'in_progress')
            ->whereNotNull('next_step_due_at')
            ->where('next_step_due_at', '<=', now())
            ->whereHas('campaign', fn ($q) => $q->where('status', 'running'))
            ->whereHas('contact', $tzFilter)
            ->with(['campaign', 'contact'])
            ->orderBy('id')
            ->chunkById(50, function ($dueFollowups) use (&$sentCount, $batchLimit, $mailbox, $todayStats) {
                foreach ($dueFollowups as $recipient) {
                    if ($sentCount >= $batchLimit) {
                        return false;
                    }
                    if (!$recipient->campaign->isWithinSendingWindow()) {
                        continue;
                    }
                    if ($this->sendNextStep($recipient, $mailbox)) {
                        $sentCount++;
                        $todayStats->increment('sent_followup');
                    }
                }
                return $sentCount < $batchLimit;
            });

        // -------------------------------------------------------------
        // PRIORITY 2: New Step 1 sends (if quota remains)
        // -------------------------------------------------------------
        if ($sentCount < $batchLimit) {
            $runningCampaigns = $mailbox->campaigns()->where('status', 'running')->get();
            $eligibleCampaignIds = $runningCampaigns
                ->filter(fn ($c) => $c->isWithinSendingWindow())
                ->pluck('id');

            if ($eligibleCampaignIds->isNotEmpty()) {
                CampaignRecipient::whereIn('campaign_id', $eligibleCampaignIds)
                    ->where('status', 'queued')
                    ->where(function ($q) use ($mailbox) {
                        $q->whereNull('mailbox_id')->orWhere('mailbox_id', $mailbox->id);
                    })
                    ->whereHas('contact', $tzFilter)
                    ->with('contact')
                    ->orderBy('id')
                    ->chunkById(50, function ($newRecipients) use (&$sentCount, $batchLimit, $mailbox, $todayStats) {
                        foreach ($newRecipients as $recipient) {
                            if ($sentCount >= $batchLimit) {
                                return false;
                            }

                            if (!$recipient->mailbox_id) {
                                $recipient->update([
                                    'mailbox_id' => $mailbox->id,
                                    'assigned_at' => now(),
                                ]);
                            }

                            if ($this->sendNextStep($recipient, $mailbox)) {
                                $sentCount++;
                                $todayStats->increment('sent_new');
                            }
                        }
                        return $sentCount < $batchLimit;
                    });
            }
        }

        return [
            'status' => 'success',
            'sent' => $sentCount,
            'remaining_quota' => max(0, $effectiveLimit - ($totalSentToday + $sentCount)),
        ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Send the current step for a recipient.
     */
    public function sendNextStep(CampaignRecipient $recipient, Mailbox $mailbox): bool
    {
        // Pre-send safety checks
        if ($recipient->isStopped()) {
            return false;
        }

        $contact = $recipient->contact;
        $campaign = $recipient->campaign;

        // Recipient Timezone-Aware Sending (e.g. US/CA/AU 8am-5pm local time)
        if (!$contact->isWithinLocalBusinessHours(8, 17)) {
            return false;
        }

        if (Suppression::isSuppressed($campaign->user_id, $contact->email)) {
            $recipient->update([
                'status' => 'unsubscribed',
                'stopped_reason' => 'Contact found in suppression list before send',
            ]);
            return false;
        }

        // Phone-only lead safeguard (do not dispatch emails to generated phone placeholders)
        if (str_ends_with($contact->email, '@coldlead.local') || !filter_var($contact->email, FILTER_VALIDATE_EMAIL)) {
            $recipient->update([
                'status' => 'skipped',
                'stopped_reason' => 'Phone-only lead without valid email address (use USA Power Dialer)',
            ]);
            return false;
        }

        $step = $campaign->steps()->where('step_number', $recipient->current_step_number)->first();
        if (!$step || !$step->is_active) {
            $recipient->update(['status' => 'completed']);
            return false;
        }

        // 1-to-1 AI Personalization Engine Safety Gate:
        // Must verify an approved draft exists BEFORE initiating send or creating EmailSend record!
        // Never fall back to generic/empty template when AI mode is active.
        $approvedDraft = null;
        if ($campaign->is_ai_personalized) {
            $approvedDraft = $recipient->personalizationDrafts()
                ->where('step_number', $recipient->current_step_number)
                ->where('review_status', 'approved')
                ->latest()
                ->first();

            if (!$approvedDraft) {
                // Hold in queue - do NOT create sending record or fallback to generic template
                return false;
            }
        }

        // Prepare email send record (Idempotent: unique on recipient_id + step_id)
        $idempotencyKey = EmailSend::generateIdempotencyKey($recipient->id, $step->id);
        $rfcMessageId = EmailSend::generateRfcMessageId();

        $emailSend = EmailSend::firstOrCreate(
            [
                'campaign_recipient_id' => $recipient->id,
                'campaign_step_id' => $step->id,
            ],
            [
                'mailbox_id' => $mailbox->id,
                'status' => 'sending',
                'rfc_message_id' => $rfcMessageId,
                'idempotency_key' => $idempotencyKey,
                'attempted_at' => now(),
            ]
        );

        // If already sent, do not re-send
        if ($emailSend->isSent()) {
            return false;
        }

        // Reconcile existing 'sending' rows to prevent duplicate sends across crashes/overlaps
        if (!$emailSend->wasRecentlyCreated && $emailSend->status === 'sending') {
            if ($emailSend->attempted_at && $emailSend->attempted_at->gt(now()->subMinutes(5))) {
                return false;
            }

            $existingProviderId = $this->mailProvider->findSentByMessageId($mailbox, $emailSend->rfc_message_id);
            if ($existingProviderId !== null) {
                $emailSend->update([
                    'status' => 'sent',
                    'provider_message_id' => $existingProviderId,
                    'sent_at' => now(),
                ]);
                $this->advanceRecipientAfterSend($recipient, $campaign, $recipient->thread_id);
                return false;
            }

            $emailSend->update(['attempted_at' => now()]);
        }

        $abVariant = null;
        if ($campaign->is_ai_personalized && $approvedDraft) {
            $renderedSubject = $approvedDraft->subject;
            $renderedBody = $approvedDraft->body;
        } else {
            // Render template with Spintax and variables
            $variables = array_merge([
                'email' => $contact->email,
                'first_name' => $contact->first_name,
                'last_name' => $contact->last_name,
                'company' => $contact->company,
                'website' => $contact->website,
            ], $contact->custom_variables ?? []);

            $rawSubject = $step->subject_template ?: '';
            if (!empty($step->subject_b_template)) {
                $winner = $this->pickAbWinner($step);
                $abVariant = $winner ?? (($recipient->id % 2 === 0) ? 'A' : 'B');
                $rawSubject = $abVariant === 'B' ? $step->subject_b_template : ($step->subject_template ?: '');
                $emailSend->update(['ab_variant' => $abVariant]);
            }

            $renderedSubject = $this->templateParser->parse($rawSubject, $variables);
            $renderedBody = $this->templateParser->parse($step->body_template, $variables, true);
        }

        if (!empty($mailbox->signature)) {
            $renderedBody .= "\n\n" . $mailbox->signature;
        }

        // Get last sent message ID for threading follow-ups
        $lastSend = null;
        if ($recipient->current_step_number > 1) {
            $lastSend = EmailSend::where('campaign_recipient_id', $recipient->id)
                ->where('status', 'sent')
                ->latest('sent_at')
                ->first();
        }

        $inReplyTo = $lastSend?->rfc_message_id;
        $references = $lastSend?->rfc_message_id;

        $unsubToken = $contact->unsubscribe_token ?: \App\Models\Contact::generateUnsubscribeToken($contact->email);
        $unsubUrl = url("/unsubscribe/" . $unsubToken);
        $postalAddress = SystemSetting::get('company_postal_address', 'TechPeaks Solutions, 1209 Mountain Road PL NE, Ste R, Albuquerque, NM 87110');

        // Visible Unsubscribe & Physical Address Footer (CAN-SPAM & Google/Yahoo 2024 compliance)
        $unsubFooterHtml = "\n\n<p style=\"font-size: 11px; color: #94a3b8; margin-top: 24px; padding-top: 12px; border-top: 1px solid #e2e8f0; font-family: sans-serif;\">"
            . e($postalAddress) . "<br>"
            . "If you'd prefer not to hear from us again, please <a href=\"{$unsubUrl}\" style=\"color: #64748b; text-decoration: underline;\">unsubscribe here</a>."
            . "</p>";

        $renderedBodyHtml = $renderedBody . $unsubFooterHtml;
        $renderedBodyText = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $renderedBody)) . "\n\n---\n{$postalAddress}\nTo stop receiving these emails, unsubscribe here: {$unsubUrl}";

        $headers = [
            'List-Unsubscribe' => "<{$unsubUrl}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];

        $outgoing = new OutgoingMessage(
            toEmail: $contact->email,
            toName: $contact->full_name,
            subject: $renderedSubject,
            bodyHtml: $renderedBodyHtml,
            bodyText: $renderedBodyText,
            rfcMessageId: $emailSend->rfc_message_id,
            inReplyTo: $inReplyTo,
            references: $references,
            threadId: $recipient->thread_id,
            headers: $headers
        );

        $sendResult = $this->mailProvider->send($mailbox, $outgoing);

        if ($sendResult->success) {
            $emailSend->update([
                'status' => 'sent',
                'provider_message_id' => $sendResult->providerMessageId,
                'thread_id' => $sendResult->threadId,
                'sent_at' => now(),
            ]);

            if ($mailbox->rate_limit_hits > 0 || $mailbox->rate_limited_at !== null) {
                $mailbox->update(['rate_limit_hits' => 0, 'rate_limited_at' => null]);
            }

            $this->advanceRecipientAfterSend($recipient, $campaign, $sendResult->threadId);

            return true;
        }

        $emailSend->update([
            'status' => 'failed',
            'error_code' => $sendResult->errorCode,
            'error_message' => $sendResult->errorMessage,
        ]);

        // Use structured flags / exact HTTP status codes instead of loose substring matching
        $code = (string) ($sendResult->errorCode ?? '');
        $msgLower = strtolower((string) ($sendResult->errorMessage ?? ''));
        $isAuthError = $sendResult->isAuthError || $code === '401' || str_contains($msgLower, 'invalid_grant');
        $isRateLimited = $sendResult->isRateLimited || $code === '429' || $code === '503';

        $newStatus = $isAuthError ? 'needs_reauth' : ($isRateLimited ? 'rate_limited' : null);

        // Only penalize mailbox error counter for mailbox/transport/auth/rate errors (not recipient-level 550/400)
        if ($newStatus || !in_array($code, ['400', '550', '551', '553'], true)) {
            $mailbox->todayStats()->increment('errors');
        }

        if ($newStatus) {
            $updateData = [
                'connection_status' => $newStatus,
                'paused_reason' => mb_substr((string) $sendResult->errorMessage, 0, 250),
            ];
            if ($newStatus === 'rate_limited') {
                $updateData['rate_limited_at'] = now();
                $updateData['rate_limit_hits'] = ($mailbox->rate_limit_hits ?? 0) + 1;
            }
            $mailbox->update($updateData);
            if (Cache::add("alert_mailbox_{$mailbox->id}_{$newStatus}", true, now()->addHours(2))) {
                app(AlertService::class)->sendMailboxAlert(
                    $mailbox->email_address,
                    $newStatus,
                    (string) ($sendResult->errorMessage ?? 'Send error')
                );
            }
        }

        return false;
    }

    protected function advanceRecipientAfterSend(CampaignRecipient $recipient, Campaign $campaign, ?string $threadId): void
    {
        if (!$recipient->thread_id && $threadId) {
            $recipient->thread_id = $threadId;
        }

        $nextStepNumber = $recipient->current_step_number + 1;
        $nextStep = $campaign->steps()->where('step_number', $nextStepNumber)->first();

        if ($nextStep && $nextStep->is_active) {
            $dueAt = now()->addDays($nextStep->delay_days)->addHours($nextStep->delay_hours);
            $recipient->update([
                'status' => 'in_progress',
                'current_step_number' => $nextStepNumber,
                'next_step_due_at' => $dueAt,
            ]);
        } else {
            $recipient->update([
                'status' => 'completed',
                'next_step_due_at' => null,
            ]);
        }
    }

    /**
     * Automatically pick winning A/B subject variant after sufficient sample size.
     */
    public function pickAbWinner(CampaignStep $step, int $minSendsPerVariant = 50): ?string
    {
        $stats = [];
        foreach (['A', 'B'] as $variant) {
            $sent = EmailSend::where('campaign_step_id', $step->id)
                ->where('ab_variant', $variant)
                ->where('status', 'sent')
                ->count();
            $replied = EmailSend::where('campaign_step_id', $step->id)
                ->where('ab_variant', $variant)
                ->where('status', 'sent')
                ->whereHas('campaignRecipient', fn ($q) => $q->where('status', 'replied'))
                ->count();
            $stats[$variant] = [
                'sent' => $sent,
                'rate' => $sent > 0 ? ($replied / $sent) * 100 : 0.0,
            ];
        }

        if ($stats['A']['sent'] < $minSendsPerVariant || $stats['B']['sent'] < $minSendsPerVariant) {
            return null;
        }

        $diff = $stats['A']['rate'] - $stats['B']['rate'];
        if ($diff >= 5.0) return 'A';
        if ($diff <= -5.0) return 'B';

        return null;
    }
}
