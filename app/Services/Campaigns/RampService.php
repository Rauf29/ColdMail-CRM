<?php

namespace App\Services\Campaigns;

use App\Models\Mailbox;
use Carbon\Carbon;

class RampService
{
    /**
     * Standard ramp steps: [Step => Daily Limit]
     */
    public const RAMP_SCHEDULE = [
        1 => 10,
        2 => 15,
        3 => 20,
        4 => 25,
        5 => 30, // Standard max cap
    ];

    public const MAX_STANDARD_LIMIT = 30;
    public const BOUNCE_THRESHOLD_PERCENT = 4.0; // Above 4% triggers hold or step-back
    public const MIN_UTILIZATION_PERCENT = 70.0; // 70% of quota used before advancing

    /**
     * Start the ramp for a newly verified/confirmed mailbox.
     */
    public function initializeRamp(Mailbox $mailbox): void
    {
        $mailbox->update([
            'ramp_step' => 1,
            'daily_limit_current' => self::RAMP_SCHEDULE[1],
            'daily_limit_target' => self::MAX_STANDARD_LIMIT,
            'ramp_started_at' => now(),
            'ramp_paused_reason' => null,
        ]);
    }

    /**
     * Attempt to advance a mailbox to the next ramp step.
     */
    public function advanceRamp(Mailbox $mailbox): array
    {
        // 1. If mailbox already at standard max (30), no need to auto-ramp further
        if ($mailbox->daily_limit_current >= self::MAX_STANDARD_LIMIT) {
            return [
                'advanced' => false,
                'reason' => 'Already at standard max limit (30). Custom cap required to exceed.',
            ];
        }

        // 2. Check mailbox connection health
        if (!$mailbox->isHealthy()) {
            return [
                'advanced' => false,
                'reason' => "Mailbox status is {$mailbox->connection_status}; ramp paused.",
            ];
        }

        // 3. Inspect recent stats (last 3 active days)
        $recentStats = $mailbox->dailyStats()
            ->orderBy('date', 'desc')
            ->limit(3)
            ->get();

        if ($recentStats->count() < 3) {
            return [
                'advanced' => false,
                'reason' => 'Needs at least 3 active days of data to advance.',
            ];
        }

        $totalSent = $recentStats->sum(fn ($s) => $s->sent_new + $s->sent_followup);
        $totalBounced = $recentStats->sum('bounced');
        $totalErrors = $recentStats->sum('errors');

        // Check bounce rate
        if ($totalSent > 0) {
            $bounceRate = ($totalBounced / $totalSent) * 100;
            if ($bounceRate > self::BOUNCE_THRESHOLD_PERCENT) {
                // Step back 1 ramp step if possible
                $this->stepBackRamp($mailbox, "High bounce rate ({$bounceRate}%)");
                return [
                    'advanced' => false,
                    'stepped_back' => true,
                    'reason' => "Bounce rate ({$bounceRate}%) exceeded safe threshold. Stepped back.",
                ];
            }
        }

        // Check if mailbox had errors
        if ($totalErrors > 0) {
            return [
                'advanced' => false,
                'reason' => "Mailbox had {$totalErrors} recent errors. Ramp held.",
            ];
        }

        // Check minimum utilization (sent at least 70% of current limit)
        $expectedMinSent = ($mailbox->daily_limit_current * 3) * (self::MIN_UTILIZATION_PERCENT / 100);
        if ($totalSent < $expectedMinSent) {
            return [
                'advanced' => false,
                'reason' => "Low volume ({$totalSent}/{$expectedMinSent} sent). Ramp held safely.",
            ];
        }

        // All checks passed -> advance to next step
        $nextStep = $mailbox->ramp_step + 1;
        $nextLimit = self::RAMP_SCHEDULE[$nextStep] ?? self::MAX_STANDARD_LIMIT;

        $mailbox->update([
            'ramp_step' => $nextStep,
            'daily_limit_current' => min($nextLimit, self::MAX_STANDARD_LIMIT),
        ]);

        return [
            'advanced' => true,
            'new_step' => $nextStep,
            'new_limit' => $mailbox->daily_limit_current,
        ];
    }

    /**
     * Step back ramp if health issues occur.
     */
    public function stepBackRamp(Mailbox $mailbox, string $reason): void
    {
        $prevStep = max(1, $mailbox->ramp_step - 1);
        $prevLimit = self::RAMP_SCHEDULE[$prevStep] ?? self::RAMP_SCHEDULE[1];

        $mailbox->update([
            'ramp_step' => $prevStep,
            'daily_limit_current' => $prevLimit,
            'ramp_paused_reason' => $reason,
        ]);
    }
}
