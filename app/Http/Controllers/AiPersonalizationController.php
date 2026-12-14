<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\PersonalizationDraft;
use App\Services\Ai\GoogleLocalFinderService;
use App\Services\Ai\PersonalizationOrchestrator;
use App\Services\Ai\WebsiteAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AiPersonalizationController extends Controller
{
    public function __construct(
        protected PersonalizationOrchestrator $orchestrator,
        protected WebsiteAuditService $auditService,
        protected GoogleLocalFinderService $competitorService
    ) {}

    /**
     * Launch batch pre-generation of AI drafts for a campaign.
     */
    public function generateCampaignDrafts(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $limit = min((int) $request->input('limit', 500), 1000);
        $stepNumber = (int) $request->input('step_number', 1);

        if ($request->boolean('sync')) {
            $stats = $this->orchestrator->batchOrchestrateCampaign($campaign, $limit, $stepNumber);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Generated {$stats['processed']} drafts ({$stats['pending_review']} ready for approval, {$stats['needs_review']} flagged for review).",
                    'stats' => $stats,
                ]);
            }

            return back()->with('success', "AI Personalization batch complete! {$stats['processed']} drafts generated ({$stats['pending_review']} passed validation, {$stats['needs_review']} need quick review).");
        }

        // Dispatch to background queue worker to avoid 504 Gateway Time-out
        \App\Jobs\GenerateCampaignAiDraftsJob::dispatch($campaign, $limit, $stepNumber);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "AI draft generation started in the background for up to {$limit} leads. The Queue Worker is processing them now.",
            ]);
        }

        return back()->with('success', "🚀 AI draft generation started in background for up to {$limit} leads! The background worker is auditing websites and writing personalized copy. Refresh this page in a moment to review and approve.");
    }

    /**
     * 1-Click Approve all drafts that passed validation.
     */
    public function approveAll(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $stepNumber = (int) $request->input('step_number', 1);
        $count = $this->orchestrator->approveAllPassing($campaign, $stepNumber);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'approved_count' => $count]);
        }

        return back()->with('success', "Approved {$count} AI personalized drafts. They will now be sent according to your campaign schedule!");
    }

    /**
     * Approve a single draft.
     */
    public function approveDraft(PersonalizationDraft $draft)
    {
        abort_unless($draft->campaign->user_id === Auth::id(), 403);

        $draft->approve();

        return response()->json(['success' => true, 'message' => 'Draft approved successfully.']);
    }

    /**
     * Reject a single draft.
     */
    public function rejectDraft(PersonalizationDraft $draft)
    {
        abort_unless($draft->campaign->user_id === Auth::id(), 403);

        $draft->reject();

        return response()->json(['success' => true, 'message' => 'Draft rejected.']);
    }

    /**
     * Update/edit subject or body of a draft.
     */
    public function updateDraft(Request $request, PersonalizationDraft $draft)
    {
        abort_unless($draft->campaign->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'auto_approve' => ['nullable', 'boolean'],
        ]);

        $draft->update([
            'subject' => $validated['subject'],
            'body' => $validated['body'],
            'review_status' => !empty($validated['auto_approve']) ? 'approved' : $draft->review_status,
            'approved_at' => !empty($validated['auto_approve']) ? now() : $draft->approved_at,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Draft updated successfully.',
            'draft' => $draft,
        ]);
    }

    /**
     * Standalone on-demand website audit for a contact.
     */
    public function auditContact(Request $request, Contact $contact)
    {
        abort_unless($contact->isAccessibleBy(Auth::user()), 403);

        $audit = $this->auditService->auditContact($contact, true);

        if (!$audit) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'error' => 'Unable to audit website. Check URL or website availability.'], 422);
            }
            return back()->with('error', 'Unable to audit website. Check URL or website availability.');
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'audit' => $audit]);
        }

        return back()->with('status', "Website audit complete ({$audit->load_time_seconds}s, {$audit->cms}).");
    }

    /**
     * Standalone competitor benchmark search for a contact.
     */
    public function findCompetitor(Contact $contact)
    {
        abort_unless($contact->user_id === Auth::id(), 403);

        $competitor = $this->competitorService->findForContact($contact);

        if (!$competitor) {
            return response()->json(['success' => false, 'error' => 'No local competitor identified for this contact.'], 422);
        }

        return response()->json(['success' => true, 'competitor' => $competitor]);
    }

    /**
     * Real-time AI personalization telemetry & processing status.
     */
    public function getAiStatus(Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $totalRecipients = $campaign->recipients()->count();
        $drafts = \App\Models\PersonalizationDraft::where('campaign_id', $campaign->id)->get();
        $pendingReview = $drafts->where('review_status', 'pending_review')->count();
        $approved = $drafts->where('review_status', 'approved')->count();
        $needsReview = $drafts->where('review_status', 'needs_review')->count();
        $totalGenerated = $drafts->count();

        $isProcessing = \Illuminate\Support\Facades\DB::table('jobs')
            ->where(function ($q) {
                $q->where('payload', 'like', '%GenerateCampaignAiDraftsJob%')
                  ->orWhere('payload', 'like', '%RegenerateFlaggedAiDraftsJob%');
            })
            ->where(function ($q) use ($campaign) {
                $q->where('payload', 'like', "%i:{$campaign->id};%")
                  ->orWhere('payload', 'like', "%\"id\":{$campaign->id}%");
            })
            ->exists();

        return response()->json([
            'total_recipients' => $totalRecipients,
            'total_generated' => $totalGenerated,
            'pending_review' => $pendingReview,
            'approved' => $approved,
            'needs_review' => $needsReview,
            'is_processing' => $isProcessing,
            'percent' => $totalRecipients > 0 ? round(($totalGenerated / $totalRecipients) * 100, 1) : 0,
        ]);
    }

    /**
     * Re-generate a single draft using active AI provider on-demand.
     */
    public function regenerateDraft(PersonalizationDraft $draft)
    {
        abort_unless($draft->campaign->user_id === Auth::id(), 403);

        $recipient = $draft->recipient;
        $campaign = $draft->campaign;

        $newDraft = $this->orchestrator->orchestrateRecipient($recipient, $campaign, $draft->step_number, true);

        return response()->json([
            'success' => true,
            'message' => 'Draft re-generated with active AI provider.',
            'draft' => [
                'id' => $newDraft->id,
                'subject' => $newDraft->subject,
                'body' => $newDraft->body,
                'status' => $newDraft->review_status,
                'validationPassed' => $newDraft->validation_passed,
                'validationNotes' => $newDraft->validation_notes,
                'aiModel' => $newDraft->ai_model,
            ]
        ]);
    }

    /**
     * Batch re-generate flagged/needs_review drafts using active AI provider.
     */
    public function regenerateFlagged(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        @set_time_limit(180);

        $limit = min((int) $request->input('limit', 10), 500);
        $isSync = $request->boolean('sync', false);

        if ($isSync) {
            // Live sync execution: limit to max 10 to avoid any HTTP timeout
            $limit = min($limit, 10);
            $flaggedDrafts = PersonalizationDraft::where('campaign_id', $campaign->id)
                ->where('review_status', 'needs_review')
                ->with('recipient')
                ->take($limit)
                ->get();

            $count = 0;
            foreach ($flaggedDrafts as $draft) {
                if ($draft->recipient) {
                    try {
                        $this->orchestrator->orchestrateRecipient($draft->recipient, $campaign, $draft->step_number, true);
                        $count++;
                    } catch (\Throwable $e) {
                        Log::warning("Live re-generation error for draft #{$draft->id}: " . $e->getMessage());
                    }
                }
            }

            $remainingFlagged = PersonalizationDraft::where('campaign_id', $campaign->id)
                ->where('review_status', 'needs_review')
                ->count();

            return response()->json([
                'success' => true,
                'regenerated' => $count,
                'remaining_flagged' => $remainingFlagged,
                'message' => "Successfully re-generated {$count} flagged drafts with active AI."
            ]);
        }

        // Background queue dispatch for bulk re-generation (up to 500)
        \App\Jobs\RegenerateFlaggedAiDraftsJob::dispatch($campaign, $limit);

        return response()->json([
            'success' => true,
            'queued' => true,
            'message' => "Background re-generation job dispatched for flagged drafts. Tracking live progress..."
        ]);
    }
}
