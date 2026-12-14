<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\Ai\PersonalizationOrchestrator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateCampaignAiDraftsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Timeout for the queue worker to process this batch (in seconds).
     */
    public int $timeout = 900;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 1;

    public function __construct(
        public Campaign $campaign,
        public int $limit = 500,
        public int $stepNumber = 1
    ) {}

    public function handle(PersonalizationOrchestrator $orchestrator): void
    {
        Log::info("Starting background AI draft generation for Campaign #{$this->campaign->id} (Limit: {$this->limit}, Step: {$this->stepNumber})");

        try {
            $stats = $orchestrator->batchOrchestrateCampaign($this->campaign, $this->limit, $this->stepNumber);
            Log::info("Completed background AI draft generation for Campaign #{$this->campaign->id}: " . json_encode($stats));
        } catch (\Throwable $e) {
            Log::error("Failed background AI draft generation for Campaign #{$this->campaign->id}: " . $e->getMessage());
            throw $e;
        }
    }
}
