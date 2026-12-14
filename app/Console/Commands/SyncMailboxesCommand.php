<?php

namespace App\Console\Commands;

use App\Models\BounceEvent;
use App\Models\CampaignRecipient;
use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Services\Ai\GeminiService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Notifications\AlertService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncMailboxesCommand extends Command
{
    protected $signature = 'mailboxes:sync {--time-box=90 : Maximum execution time in seconds}';
    protected $description = 'Sync incoming replies and bounce notifications incrementally from Gmail accounts within a time-box';

    public function handle(MailboxProviderInterface $mailProvider, AlertService $alertService): int
    {
        $timeBox = (int) $this->option('time-box');
        $startTime = microtime(true);

        $this->info("Starting mailbox sync with {$timeBox}s time-box...");

        // Prioritize oldest synced mailboxes first
        $mailboxes = Mailbox::where('connection_status', 'connected')
            ->orderBy('last_synced_at', 'asc')
            ->get();

        if ($mailboxes->isEmpty()) {
            $this->info("No connected mailboxes to sync.");
            return Command::SUCCESS;
        }

        $totalProcessed = 0;
        $repliesDetected = 0;

        foreach ($mailboxes as $mailbox) {
            // Check time-box ceiling
            if ((microtime(true) - $startTime) >= ($timeBox - 5)) {
                $this->warn("Time-box ceiling ({$timeBox}s) approaching. Halting sync safely.");
                break;
            }

            $this->line("Syncing {$mailbox->email_address}...");
            $syncResult = $mailProvider->syncReplies($mailbox, 20);

            if (!$syncResult['success']) {
                $err = $syncResult['error'] ?? 'Unknown error';
                $this->error("Failed to sync {$mailbox->email_address}: {$err}");
                $mailbox->todayStats()->increment('errors');
                $this->handleSyncError($mailbox, $err, $alertService);
                continue;
            }

            $messages = $syncResult['messages'] ?? [];
            foreach ($messages as $msgData) {
                // Check if message already recorded in database
                $exists = EmailMessage::where('mailbox_id', $mailbox->id)
                    ->where('provider_message_id', $msgData['provider_message_id'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                // Classify message (simple heuristic for auto-reply / OOO vs human)
                $classification = $this->classifyMessage($msgData['subject'] ?? '', $msgData['snippet'] ?? '');

                $emailMsg = EmailMessage::create([
                    'mailbox_id' => $mailbox->id,
                    'provider_message_id' => $msgData['provider_message_id'],
                    'thread_id' => $msgData['thread_id'],
                    'rfc_message_id' => $msgData['rfc_message_id'] ?? null,
                    'in_reply_to' => $msgData['in_reply_to'] ?? null,
                    'direction' => 'incoming',
                    'classification' => $classification,
                    'from_email' => $this->extractEmail($msgData['from'] ?? ''),
                    'from_name' => $this->extractName($msgData['from'] ?? ''),
                    'to_email' => $mailbox->email_address,
                    'subject' => $msgData['subject'] ?? '',
                    'body_snippet' => $msgData['snippet'] ?? '',
                    'received_at' => now(),
                ]);

                // -------------------------------------------------------------
                // STOP-ON-REPLY: If Human Reply, cancel all future follow-ups!
                // -------------------------------------------------------------
                if ($classification === 'human_reply') {
                    $intent = app(GeminiService::class)->classifyReply($emailMsg->subject ?? '', $emailMsg->body_snippet ?? '');
                    $emailMsg->update(['ai_intent' => $intent]);

                    $recipient = CampaignRecipient::where(function ($q) use ($emailMsg) {
                        $q->where('thread_id', $emailMsg->thread_id)
                          ->orWhereHas('contact', fn ($cq) => $cq->where('email', $emailMsg->from_email));
                    })
                    ->whereIn('status', ['queued', 'in_progress'])
                    ->first();

                    if ($recipient) {
                        $recipient->update([
                            'status' => 'replied',
                            'replied_at' => now(),
                            'next_step_due_at' => null,
                            'stopped_reason' => 'Human reply detected via sync',
                        ]);

                        $emailMsg->update(['contact_id' => $recipient->contact_id]);
                        if (in_array($intent, ['interested', 'not_interested'], true)) {
                            $recipient->contact?->update(['lead_status' => $intent]);
                        } elseif ($intent === 'wrong_person') {
                            $recipient->contact?->update(['lead_status' => 'not_interested']);
                        }
                        $repliesDetected++;

                        // Dispatch Telegram Bot & Discord Live Alert!
                        $alertService->sendReplyAlert(
                            leadEmail: $emailMsg->from_email,
                            mailboxEmail: $mailbox->email_address,
                            campaignName: $recipient->campaign->name . ($intent === 'interested' ? ' [🔥 INTERESTED]' : ''),
                            snippet: $emailMsg->body_snippet,
                            threadId: $emailMsg->thread_id
                        );

                        $this->info(">>> Lead replied ({$intent}): {$emailMsg->from_email}! Future follow-ups cancelled.");
                    }
                } elseif ($classification === 'auto_reply') {
                    $emailMsg->update(['ai_intent' => 'out_of_office']);
                    CampaignRecipient::where(function ($q) use ($emailMsg) {
                        $q->where('thread_id', $emailMsg->thread_id)
                          ->orWhereHas('contact', fn ($cq) => $cq->where('email', $emailMsg->from_email));
                    })
                    ->whereIn('status', ['queued', 'in_progress'])
                    ->update(['next_step_due_at' => now()->addDays(5)]);
                } elseif ($classification === 'bounce') {
                    $this->handleBounceMessage($mailbox, $emailMsg, $alertService);
                } elseif ($classification === 'unsubscribe_request') {
                    Suppression::suppress($mailbox->user_id, $emailMsg->from_email, 'unsubscribed', 'reply_text');
                    CampaignRecipient::whereHas('contact', fn ($cq) => $cq->where('email', $emailMsg->from_email))
                        ->whereIn('status', ['queued', 'in_progress'])
                        ->update([
                            'status' => 'unsubscribed',
                            'next_step_due_at' => null,
                            'stopped_reason' => 'Unsubscribe requested via reply',
                        ]);
                }

                $totalProcessed++;
            }
        }

        $this->info("Sync completed. Processed: {$totalProcessed} new messages, Human Replies: {$repliesDetected}.");
        return Command::SUCCESS;
    }

    protected function classifyMessage(string $subject, string $snippet): string
    {
        $text = strtolower($subject . ' ' . $snippet);

        // 1. Bounce / DSN patterns (must run before auto_reply!)
        $bouncePatterns = [
            'delivery status notification',
            'failure notice',
            'undeliverable',
            'mail delivery subsystem',
            'mailer-daemon',
            'address rejected',
            'user unknown',
            'does not exist',
            'mailbox unavailable',
            '550 5.1.1',
            '550-5.1.1',
            'returned mail',
        ];

        foreach ($bouncePatterns as $pattern) {
            if (str_contains($text, $pattern)) {
                return 'bounce';
            }
        }

        // 2. Auto-reply / Out of office patterns
        $autoReplyPatterns = [
            'out of office',
            'automatic reply',
            'autoreply',
            'auto-reply',
            'i am away',
            'on leave',
            'vacation notice',
        ];

        foreach ($autoReplyPatterns as $pattern) {
            if (str_contains($text, $pattern)) {
                return 'auto_reply';
            }
        }

        // 3. Unsubscribe request patterns
        if (str_contains($text, 'unsubscribe') || str_contains($text, 'remove me') || str_contains($text, 'stop emailing')) {
            return 'unsubscribe_request';
        }

        return 'human_reply';
    }

    protected function handleBounceMessage(Mailbox $mailbox, EmailMessage $emailMsg, AlertService $alertService): void
    {
        $text = strtolower(($emailMsg->subject ?? '') . ' ' . ($emailMsg->body_snippet ?? ''));
        $isHard = preg_match('/\b5\.\d\.\d\b|550|user unknown|does not exist|address rejected|no such user|invalid recipient/i', $text) === 1;
        $bounceType = $isHard ? 'hard' : 'soft';

        $recipient = CampaignRecipient::where('thread_id', $emailMsg->thread_id)->first();
        $bouncedEmail = $recipient?->contact?->email;

        if (!$bouncedEmail && preg_match_all('/[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}/i', $text, $matches)) {
            foreach ($matches[0] as $candidate) {
                $candidate = strtolower($candidate);
                if ($candidate !== strtolower($mailbox->email_address) && !str_contains($candidate, 'mailer-daemon') && !str_contains($candidate, 'postmaster')) {
                    $bouncedEmail = $candidate;
                    break;
                }
            }
        }

        if ($bouncedEmail) {
            if (!$recipient) {
                $recipient = CampaignRecipient::whereHas('contact', fn ($q) => $q->where('email', $bouncedEmail))
                    ->where('mailbox_id', $mailbox->id)
                    ->whereIn('status', ['queued', 'in_progress', 'completed'])
                    ->latest()
                    ->first();
            }

            BounceEvent::create([
                'mailbox_id' => $mailbox->id,
                'recipient_email' => $bouncedEmail,
                'bounce_type' => $bounceType,
                'diagnostic_code' => mb_substr($emailMsg->body_snippet ?? '', 0, 500),
                'detected_at' => now(),
            ]);

            if ($recipient) {
                $recipient->update([
                    'status' => 'bounced',
                    'next_step_due_at' => null,
                    'stopped_reason' => ucfirst($bounceType) . ' bounce detected via sync',
                ]);
                $recipient->contact?->update(['lead_status' => 'bounced']);
            }

            if ($bounceType === 'hard') {
                Suppression::suppress($mailbox->user_id, $bouncedEmail, 'hard_bounce', 'dsn_sync');
            }
        }

        $stats = $mailbox->todayStats();
        $stats->increment('bounced');
        $stats->refresh();

        $totalSent = $stats->sent_new + $stats->sent_followup;
        $threshold = (float) SystemSetting::get('bounce_threshold_percent', 4.0);
        if ($totalSent >= 5) {
            $bounceRate = round(($stats->bounced / $totalSent) * 100, 1);
            if ($bounceRate > $threshold) {
                $mailbox->update([
                    'connection_status' => 'paused',
                    'paused_reason' => "Auto-paused: Bounce rate {$bounceRate}% exceeded {$threshold}% threshold",
                ]);
                if (Cache::add("alert_mailbox_{$mailbox->id}_bounce_pause", true, now()->addHours(2))) {
                    $alertService->sendMailboxAlert($mailbox->email_address, 'auto_paused', "Bounce rate reached {$bounceRate}% ({$stats->bounced}/{$totalSent}). Mailbox auto-paused.");
                }
            }
        }
    }

    protected function handleSyncError(Mailbox $mailbox, string $error, AlertService $alertService): void
    {
        $lower = strtolower($error);
        $newStatus = null;
        if (str_contains($lower, 'invalid_grant') || preg_match('/\b401\b/', $lower) === 1 || str_contains($lower, 'unauthorized')) {
            $newStatus = 'needs_reauth';
        } elseif (preg_match('/\b429\b/', $lower) === 1 || str_contains($lower, 'rate limit exceeded') || str_contains($lower, 'quota exceeded')) {
            $newStatus = 'rate_limited';
        }

        if ($newStatus) {
            $mailbox->update([
                'connection_status' => $newStatus,
                'paused_reason' => mb_substr($error, 0, 250),
            ]);
            if (Cache::add("alert_mailbox_{$mailbox->id}_{$newStatus}", true, now()->addHours(2))) {
                $alertService->sendMailboxAlert($mailbox->email_address, $newStatus, $error);
            }
        }
    }

    protected function extractEmail(string $from): string
    {
        if (preg_match('/<([^>]+)>/', $from, $matches)) {
            return strtolower(trim($matches[1]));
        }
        return strtolower(trim($from));
    }

    protected function extractName(string $from): ?string
    {
        if (preg_match('/^([^<]+)</', $from, $matches)) {
            return trim($matches[1], " \t\n\r\0\x0B\"'");
        }
        return null;
    }
}
