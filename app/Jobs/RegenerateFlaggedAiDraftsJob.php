<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\PersonalizationDraft;
use App\Services\Ai\PersonalizationOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RegenerateFlaggedAiDraftsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Timeout for the queue worker to process this batch (in seconds).
     */
    public int $timeout = 1800;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 1;

    public function __construct(
        public Campaign $campaign,
        public int $limit = 500
    ) {}

    public function handle(PersonalizationOrchestrator $orchestrator): void
    {
        Log::info("Starting background re-generation of flagged drafts for Campaign #{$this->campaign->id} (Limit: {$this->limit})");

        $flaggedDrafts = PersonalizationDraft::where('campaign_id', $this->campaign->id)
            ->where('review_status', 'needs_review')
            ->with('recipient')
            ->take($this->limit)
            ->get();

        $count = 0;
        foreach ($flaggedDrafts as $draft) {
            if ($draft->recipient) {
                try {
                    $orchestrator->orchestrateRecipient($draft->recipient, $this->campaign, $draft->step_number, true);
                    $count++;
                } catch (\Throwable $e) {
                    Log::warning("Failed re-generating draft #{$draft->id} for recipient {$draft->recipient->email}: " . $e->getMessage());
                }
            }
        }

        Log::info("Completed background re-generation for Campaign #{$this->campaign->id}: {$count} drafts updated.");
    }
}
