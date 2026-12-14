<?php

namespace App\Services\Ai;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\PersonalizationDraft;
use Illuminate\Support\Facades\Log;

class PersonalizationOrchestrator
{
    public function __construct(
        protected WebsiteAuditService $auditService,
        protected GoogleLocalFinderService $competitorService,
        protected GeminiPersonalizationService $geminiService
    ) {}

    /**
     * Orchestrate the complete pipeline for a single recipient:
     * Website Audit -> Competitor Benchmark -> Gemini Personalization -> Validation -> Draft.
     */
    public function orchestrateRecipient(
        CampaignRecipient $recipient,
        Campaign $campaign,
        int $stepNumber = 1,
        bool $forceReAudit = false
    ): PersonalizationDraft {
        $contact = $recipient->contact;

        // Step 1: Website Intelligence (SSRF-protected & cached)
        $audit = $this->auditService->auditContact($contact, $forceReAudit);

        // Step 2: Competitor Intelligence (Scored by rating, reviews, & rank)
        $competitor = $this->competitorService->findForContact($contact);

        // Step 3: Gemini 1-to-1 Personalization & Output Validation
        return $this->geminiService->generateDraft($recipient, $campaign, $audit, $competitor, $stepNumber);
    }

    /**
     * Batch orchestrate for queued recipients in a campaign.
     */
    public function batchOrchestrateCampaign(Campaign $campaign, int $limit = 50, int $stepNumber = 1): array
    {
        $recipients = $campaign->recipients()
            ->with(['contact.latestWebsiteAudit', 'contact.latestCompetitorAnalysis'])
            ->whereIn('status', ['queued', 'in_progress'])
            ->whereDoesntHave('personalizationDrafts', function ($q) use ($stepNumber) {
                $q->where('step_number', $stepNumber)->where('review_status', 'approved');
            })
            ->take($limit)
            ->get();

        $stats = [
            'total' => $recipients->count(),
            'processed' => 0,
            'pending_review' => 0,
            'needs_review' => 0,
            'errors' => 0,
        ];

        foreach ($recipients as $recipient) {
            try {
                $draft = $this->orchestrateRecipient($recipient, $campaign, $stepNumber);
                $stats['processed']++;

                if ($draft->review_status === 'pending_review') {
                    $stats['pending_review']++;
                } else {
                    $stats['needs_review']++;
                }

                // Micro-pause to respect rate limits
                usleep(50000); // 50ms
            } catch (\Throwable $e) {
                $stats['errors']++;
                Log::error("Personalization failed for recipient #{$recipient->id}: {$e->getMessage()}");
            }
        }

        return $stats;
    }

    /**
     * 1-Click Approve all drafts that passed validation for a campaign step.
     */
    public function approveAllPassing(Campaign $campaign, int $stepNumber = 1): int
    {
        return PersonalizationDraft::where('campaign_id', $campaign->id)
            ->where('step_number', $stepNumber)
            ->where('review_status', 'pending_review')
            ->where('validation_passed', true)
            ->update([
                'review_status' => 'approved',
                'approved_at' => now(),
            ]);
    }
}
