<?php

namespace App\Console\Commands;

use App\Models\Mailbox;
use App\Models\SystemSetting;
use App\Services\Campaigns\CampaignSendingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchCampaignSendsCommand extends Command
{
    protected $signature = 'campaign:dispatch {--batch-size=1 : Number of emails to send from the active mailbox} {--all-mailboxes : Send simultaneously from all mailboxes instead of one-by-one rotation}';
    protected $description = 'Dispatch outreach emails in Stealth Round-Robin mode (1 email per minute rotating mailboxes)';

    public function handle(CampaignSendingService $sendingService): int
    {
        if (SystemSetting::isKillSwitchActive()) {
            $this->warn("EMERGENCY KILL SWITCH IS ACTIVE. Dispatch aborted.");
            return Command::SUCCESS;
        }

        // Apply natural send-timing jitter in production/live cron runs
        if (!app()->runningUnitTests()) {
            sleep(random_int(2, 10));
        }

        $allMode = $this->option('all-mailboxes');
        $batchSize = (int) $this->option('batch-size');

        // Auto-recover temporary rate_limited mailboxes with exponential backoff: 2h -> 6h -> 24h
        Mailbox::where('connection_status', 'rate_limited')->get()->each(function (Mailbox $m) {
            $hits = max(1, (int) $m->rate_limit_hits);
            $waitHours = match (true) {
                $hits === 1 => 2,
                $hits === 2 => 6,
                default => 24,
            };
            $since = $m->rate_limited_at ?? $m->updated_at;
            if ($since && $since->lte(now()->subHours($waitHours))) {
                $m->update(['connection_status' => 'connected', 'paused_reason' => null]);
            }
        });

        // Fetch candidate mailboxes that are connected
        $candidates = Mailbox::where('connection_status', 'connected')->get();

        // Filter mailboxes that have daily quota remaining and aren't in random pacing cooldown
        $availableMailboxes = $candidates->filter(function (Mailbox $m) {
            $remaining = $m->effective_daily_limit - $m->todayStats()->total_sent;
            $inCooldown = !app()->runningUnitTests() && Cache::has("mailbox_pacing_{$m->id}");
            return $remaining > 0 && !$inCooldown;
        });

        if ($availableMailboxes->isEmpty()) {
            $this->line("All mailboxes have reached their daily limit or none connected.");
            return Command::SUCCESS;
        }

        // -------------------------------------------------------------
        // MODE A: Stealth One-by-One Round-Robin (Default)
        // -------------------------------------------------------------
        if (!$allMode) {
            // Find the mailbox whose last email send is the oldest (pure fair rotation)
            $selectedMailbox = $availableMailboxes->sortBy(function (Mailbox $m) {
                $lastSend = $m->emailSends()->where('status', 'sent')->latest('sent_at')->first();
                return $lastSend?->sent_at?->timestamp ?? 0;
            })->first();

            if ($selectedMailbox) {
                $this->line("Stealth Rotation: Selected mailbox {$selectedMailbox->email_address} (Oldest sent turn).");

                $res = $sendingService->processMailboxQueue($selectedMailbox, $batchSize);

                if (($res['status'] ?? '') === 'success') {
                    $sent = $res['sent'] ?? 0;
                    if ($sent > 0) {
                        if (!app()->runningUnitTests()) {
                            Cache::put("mailbox_pacing_{$selectedMailbox->id}", true, now()->addMinutes(random_int(3, 7)));
                        }
                        $this->info(">>> Sent {$sent} email from {$selectedMailbox->email_address}. Remaining today: {$res['remaining_quota']}.");
                    } else {
                        $this->line("No queued recipients ready for {$selectedMailbox->email_address} at this moment.");
                    }
                } else {
                    $this->line("Dispatch status for {$selectedMailbox->email_address}: " . ($res['reason'] ?? $res['status']));
                }
            }

            $this->info("Dispatch complete.");
            return Command::SUCCESS;
        }

        // -------------------------------------------------------------
        // MODE B: Simultaneous Batch Dispatch (when --all-mailboxes passed)
        // -------------------------------------------------------------
        $totalSent = 0;
        foreach ($availableMailboxes as $mailbox) {
            $res = $sendingService->processMailboxQueue($mailbox, $batchSize);

            if (($res['status'] ?? '') === 'success') {
                $sent = $res['sent'] ?? 0;
                $totalSent += $sent;
                if ($sent > 0) {
                    $this->info("Mailbox {$mailbox->email_address}: sent {$sent} emails.");
                }
            }
        }

        $this->info("Dispatch complete. Total emails sent: {$totalSent}.");
        return Command::SUCCESS;
    }
}
