<?php

namespace App\Console\Commands;

use App\Models\Mailbox;
use App\Services\Campaigns\RampService;
use Illuminate\Console\Command;

class AdvanceRampCommand extends Command
{
    protected $signature = 'ramp:advance';
    protected $description = 'Daily check to advance mailbox sending limits based on health and utilization';

    public function handle(RampService $rampService): int
    {
        $this->info("Evaluating mailbox auto ramp-up criteria...");

        $mailboxes = Mailbox::where('connection_status', 'connected')->get();

        if ($mailboxes->isEmpty()) {
            $this->line("No active mailboxes found.");
            return Command::SUCCESS;
        }

        $advancedCount = 0;
        foreach ($mailboxes as $mailbox) {
            $result = $rampService->advanceRamp($mailbox);

            if ($result['advanced']) {
                $advancedCount++;
                $this->info("Mailbox {$mailbox->email_address} ADVANCED to Step {$result['new_step']} (Daily limit: {$result['new_limit']}).");
            } else {
                $this->line("Mailbox {$mailbox->email_address}: {$result['reason']}");
            }
        }

        $this->info("Ramp evaluation completed. {$advancedCount} mailboxes advanced.");
        return Command::SUCCESS;
    }
}
