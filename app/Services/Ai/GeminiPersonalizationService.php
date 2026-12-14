<?php

namespace App\Services\Ai;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CompetitorAnalysis;
use App\Models\Contact;
use App\Models\PersonalizationDraft;
use App\Models\SystemSetting;
use App\Models\WebsiteAudit;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiPersonalizationService
{
    /**
     * Generate 1-to-1 dynamic personalized draft for a campaign recipient.
     */
    public function generateDraft(
        CampaignRecipient $recipient,
        Campaign $campaign,
        ?WebsiteAudit $audit = null,
        ?CompetitorAnalysis $competitor = null,
        int $stepNumber = 1
    ): PersonalizationDraft {
        $contact = $recipient->contact;

        $prompt = $this->buildThreeStagePrompt($contact, $campaign, $audit, $competitor, $stepNumber);
        $provider = SystemSetting::get('ai_provider', 'gemini');

        $res = $this->callActiveAi($prompt, $provider);
        if (!$res['success']) {
            return $this->createFallbackDraft($recipient, $campaign, $contact, $audit, $competitor, $stepNumber, $res['error']);
        }

        $parsed = $res['data'];
        $usedModel = $res['model'] ?? $provider;

        // Programmatic Output Validation
        $validation = $this->validateGeminiOutput($parsed, $competitor, $audit);

        return PersonalizationDraft::updateOrCreate(
            [
                'campaign_id' => $campaign->id,
                'campaign_recipient_id' => $recipient->id,
                'step_number' => $stepNumber,
            ],
            [
                'contact_id' => $contact->id,
                'subject' => $parsed['subject'] ?? "Quick question for {$contact->company}",
                'body' => $parsed['full_body'] ?? $parsed['body'] ?? '',
                'opening_hook' => $parsed['opening_hook'] ?? null,
                'opportunity_angle' => $parsed['opportunity_angle'] ?? null,
                'cta' => $parsed['cta'] ?? null,
                'referenced_competitor' => $parsed['referenced_competitor'] ?? null,
                'referenced_audit_issue' => $parsed['referenced_audit_issue'] ?? null,
                'review_status' => $validation['passed'] ? 'pending_review' : 'needs_review',
                'validation_passed' => $validation['passed'],
                'validation_notes' => $validation['notes'],
                'ai_model' => $usedModel,
            ]
        );
    }

    /**
     * Build the 3-Stage Prompt (Analyze -> Opportunity -> Generate).
     */
    public function buildThreeStagePrompt(
        Contact $contact,
        Campaign $campaign,
        ?WebsiteAudit $audit,
        ?CompetitorAnalysis $competitor,
        int $stepNumber = 1
    ): string {
        $customVars = $contact->custom_variables ?? [];
        $leadName = $contact->first_name ?: 'there';
        $company = $contact->company ?: 'your practice';
        $website = $contact->website ?: 'your website';
        $location = $contact->getCustomVariable(['city', 'target_location', 'target location', 'location'], 'your local area');
        $mapsRank = $contact->getCustomVariable(['google_maps_rank', 'google maps rank', 'rank'], 'unranked');

        $servicePitch = $campaign->ai_service_pitch ?: 'Local SEO and Mobile Speed Optimization';
        $masterInstructions = $campaign->ai_master_prompt ?: 'Write a natural, high-converting B2B cold email referencing local search visibility and website user experience.';

        $auditFacts = "None available";
        if ($audit) {
            $auditFacts = "Load time in test: {$audit->load_time_seconds}s ({$audit->load_speed_grade}). "
                . ($audit->missing_meta_desc ? "Missing homepage meta description. " : "")
                . ($audit->missing_h1 ? "Missing H1 tag. " : "")
                . "CMS: {$audit->cms}. "
                . "Audit note: {$audit->audit_summary}";
        }

        $competitorFacts = "No specific competitor benchmark provided.";
        $exactCompetitorName = null;
        if ($competitor && !empty($competitor->competitor_name)) {
            $exactCompetitorName = $competitor->competitor_name;
            $competitorFacts = "Exact Competitor: {$competitor->competitor_name} "
                . ($competitor->rating ? "({$competitor->rating}★ with {$competitor->review_count} reviews, {$competitor->rank})" : "");
        }

        $stepContext = ($stepNumber === 1)
            ? "You are writing Step #1 (initial cold pitch). Hook them with local context, reference the competitor benchmark, and mention the soft audit observation."
            : "You are writing Step #{$stepNumber} (an ultra-short gentle follow-up in the same thread). Keep it under 45 words. Reference the technical note sent earlier about their website speed/SEO and casually ask if they'd like a quick 90-second video breakdown.";

        $lengthRule = ($stepNumber === 1)
            ? "- LENGTH: Keep the entire email body strictly under 85 words."
            : "- LENGTH: Keep the follow-up body strictly under 45 words. Natural bump, no spam words.";

        $subjectRule = ($stepNumber === 1)
            ? "- SUBJECT LINE: Craft a bespoke, ultra-engaging subject line strictly following the Master Directive & tone. Keep it under 6 words, lowercase, natural (e.g. referencing company, city, or question as instructed). NEVER be generic."
            : "- SUBJECT LINE: Keep as 'Re: [previous subject]' or a short 2-3 word follow-up bump.";

        return <<<PROMPT
You are an elite B2B cold email strategist. {$stepContext}

=== LEAD DATA ===
First Name: {$leadName}
Company/Clinic: {$company}
Website: {$website}
Location: {$location}
Current Maps Rank: {$mapsRank}

=== COMPETITOR INTELLIGENCE (BENCHMARK ONLY) ===
{$competitorFacts}

=== VERIFIED WEBSITE AUDIT FINDINGS ===
{$auditFacts}

=== CAMPAIGN GOAL & SERVICE OFFERED ===
Service: {$servicePitch}
Master Directive: {$masterInstructions}

=== 3-STAGE STRATEGY ===
1. ANALYZE: Review the lead's location, their local benchmark competitor, and their technical website findings.
2. OPPORTUNITY: Identify a genuine, helpful opportunity (e.g. mobile loading speed or missing meta description) that could be holding them back from top local search rankings.
3. GENERATE: Craft both the Subject Line AND the Email Body strictly respecting the Master Directive and Copywriting Tone.

=== STRICT RULES (COMPLIANCE & PSYCHOLOGY) ===
{$subjectRule}
{$lengthRule}
- SALUTATION: If First Name is provided and not 'there', greet by name (e.g. 'Hi Dr. Smith,' or 'Hi John,'). If First Name is 'there' or empty, use 'Hi there,' or address their clinic naturally.
- RESPECTFUL TONE (NO SHAMING): Treat the competitor as a respected local benchmark, NEVER attack or shame the lead (e.g. "While researching top practices around {$location}, noticed {$exactCompetitorName} has built a strong review presence...").
- SOFT AUDIT PHRASING: Never make rigid dogmatic claims. Phrase softly: "In a recent test we ran..." or "noticed a quick opportunity on your mobile tags".
- ZERO HALLUCINATION GUARANTEE: You may ONLY mention the competitor name "{$exactCompetitorName}". If this name is blank, refer generally to "the top-rated practices in {$location}". NEVER invent or assume any other business name.
- LOW FRICTION CTA: End with a low-friction, casual question (e.g. "Open to a 2-minute video showing where mobile visitors are dropping off?").
- NO SPAM WORDS: Do NOT use "free", "guaranteed", "revolutionary", "act now", or "limited time".

Respond ONLY with valid JSON (no markdown fences, no extra text) with the following exact keys:
{
  "subject": "bespoke subject line crafted strictly following the Master Directive",
  "opening_hook": "first sentence referencing context",
  "opportunity_angle": "observation mentioning audit or opportunity",
  "cta": "closing low-friction question",
  "full_body": "complete natural email text combining hook, angle, and cta",
  "referenced_competitor": "{$exactCompetitorName}",
  "referenced_audit_issue": "the specific technical issue mentioned"
}
PROMPT;
    }

    /**
     * Validate output from Gemini to prevent hallucinations and spam triggers.
     */
    public function validateGeminiOutput(array $data, ?CompetitorAnalysis $competitor, ?WebsiteAudit $audit): array
    {
        $body = $data['full_body'] ?? $data['body'] ?? '';
        $bodyLower = strtolower($body);
        $wordCount = str_word_count($body);

        $notes = [];
        $passed = true;
        $confidenceScore = 95;
        $hallucinationRisk = 'LOW';

        // 1. Word count limit check
        if ($wordCount > 110) {
            $notes[] = "Word count ({$wordCount} words) exceeds concise cold email limit.";
            $passed = false;
            $confidenceScore -= 15;
        }

        // 2. Competitor name integrity check
        if ($competitor && !empty($competitor->competitor_name)) {
            $expectedName = strtolower(trim($competitor->competitor_name));
            $referenced = strtolower(trim((string) ($data['referenced_competitor'] ?? '')));

            if (!empty($referenced) && !str_contains($referenced, $expectedName) && !str_contains($expectedName, $referenced)) {
                $notes[] = "Competitor name mismatch: expected '{$competitor->competitor_name}' but AI referenced '{$data['referenced_competitor']}'.";
                $passed = false;
                $confidenceScore -= 20;
            }
        }

        // 3. Evidence-Based Audit Fact-Checking (Hallucination Prevention)
        if ($audit) {
            // Speed / Performance grounding:
            if (str_contains($bodyLower, 'slow') || str_contains($bodyLower, 'load speed') || str_contains($bodyLower, 'speed optimization')) {
                if ($audit->load_speed_grade === 'fast' || ($audit->load_time_seconds !== null && $audit->load_time_seconds < 1.8)) {
                    $notes[] = "Hallucination Alert: AI claimed site is slow, but audit test recorded fast load time ({$audit->load_time_seconds}s).";
                    $passed = false;
                    $confidenceScore -= 30;
                    $hallucinationRisk = 'HIGH';
                }
            }

            // Meta description grounding:
            if (str_contains($bodyLower, 'meta description') || str_contains($bodyLower, 'meta tag')) {
                if ($audit->missing_meta_desc === false) {
                    $notes[] = "Hallucination Alert: AI claimed missing meta description, but audit found a valid meta description.";
                    $passed = false;
                    $confidenceScore -= 25;
                    $hallucinationRisk = 'HIGH';
                }
            }

            // H1 tag grounding:
            if (str_contains($bodyLower, 'h1 tag') || str_contains($bodyLower, 'heading tag')) {
                if ($audit->missing_h1 === false) {
                    $notes[] = "Hallucination Alert: AI claimed missing H1 tag, but audit found an H1 tag.";
                    $passed = false;
                    $confidenceScore -= 25;
                    $hallucinationRisk = 'HIGH';
                }
            }

            // Mobile viewport grounding:
            if (str_contains($bodyLower, 'not mobile friendly') || str_contains($bodyLower, 'mobile viewport')) {
                if ($audit->mobile_viewport === true) {
                    $notes[] = "Hallucination Alert: AI claimed mobile viewport issue, but audit verified responsive viewport.";
                    $passed = false;
                    $confidenceScore -= 25;
                    $hallucinationRisk = 'HIGH';
                }
            }
        }

        // 4. Spam trigger words check
        $spamWords = ['guaranteed', '100% free', 'act now', 'urgent', 'winner', 'risk-free', 'no cost'];
        foreach ($spamWords as $spam) {
            if (stripos($body, $spam) !== false) {
                $notes[] = "Contains spam trigger phrase '{$spam}'.";
                $passed = false;
                $confidenceScore -= 25;
            }
        }

        $confidenceScore = max(10, min(100, $confidenceScore));

        return [
            'passed' => $passed,
            'confidence_score' => $confidenceScore,
            'hallucination_risk' => $hallucinationRisk,
            'notes' => !empty($notes) ? implode('; ', $notes) : "All validation criteria passed. Factual evidence verified (Confidence: {$confidenceScore}%, Hallucination Risk: {$hallucinationRisk}).",
        ];
    }

    /**
     * Generate fallback draft when AI is offline or encounters error.
     */
    protected function createFallbackDraft(
        CampaignRecipient $recipient,
        Campaign $campaign,
        Contact $contact,
        ?WebsiteAudit $audit,
        ?CompetitorAnalysis $competitor,
        int $stepNumber,
        string $errorReason
    ): PersonalizationDraft {
        $location = $contact->custom_variables['city'] ?? $contact->custom_variables['location'] ?? 'your area';
        $company = $contact->company ?: 'your company';

        $auditNote = ($audit && $audit->missing_meta_desc)
            ? "noticed your homepage is currently missing an SEO meta description"
            : "noticed a couple of quick mobile opportunities on your website";

        $competitorHook = ($competitor && $competitor->competitor_name)
            ? "While researching top practices around {$location}, noticed {$competitor->competitor_name} has built a strong local review presence."
            : "While researching local businesses around {$location}, took a look at {$company}.";

        $body = "Hi {$contact->first_name},\n\n{$competitorHook}\n\nIn a recent test we ran on your site, {$auditNote} which might be holding back your local search visibility.\n\nOpen to a quick 2-minute video showing where mobile visitors are dropping off?\n\nBest,\n";

        return PersonalizationDraft::updateOrCreate(
            [
                'campaign_id' => $campaign->id,
                'campaign_recipient_id' => $recipient->id,
                'step_number' => $stepNumber,
            ],
            [
                'contact_id' => $contact->id,
                'subject' => "Quick observation on {$company}",
                'body' => $body,
                'opening_hook' => $competitorHook,
                'opportunity_angle' => $auditNote,
                'cta' => "Open to a quick 2-minute video showing where mobile visitors are dropping off?",
                'referenced_competitor' => $competitor?->competitor_name,
                'referenced_audit_issue' => $audit ? 'Mobile/SEO opportunity' : null,
                'review_status' => 'needs_review',
                'validation_passed' => false,
                'validation_notes' => "Auto-generated fallback template. Reason: {$errorReason}",
                'ai_model' => 'rule-fallback',
            ]
        );
    }

    /**
     * Dispatch to active AI provider (Gemini, Groq, DeepSeek, OpenRouter).
     */
    protected function callActiveAi(string $prompt, string $provider): array
    {
        if ($provider === 'groq') {
            return $this->callGroq($prompt);
        }

        if ($provider === 'deepseek') {
            return $this->callDeepSeek($prompt);
        }

        if ($provider === 'openrouter') {
            return $this->callOpenRouter($prompt);
        }

        $apiKey = trim((string) SystemSetting::get('gemini_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'Gemini API key is not configured in Settings. Add your key from aistudio.google.com'];
        }

        return $this->callGemini($apiKey, $prompt);
    }

    /**
     * Call OpenRouter API with multi-model support and free fallbacks.
     */
    protected function callOpenRouter(string $prompt): array
    {
        $apiKey = trim((string) SystemSetting::get('openrouter_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'OpenRouter API Key is not configured in Settings. Get a key at openrouter.ai/keys.'];
        }

        $configuredModel = trim((string) SystemSetting::get('openrouter_model', 'google/gemma-4-31b-it:free'));
        if ($configuredModel === 'meta-llama/llama-3.3-70b-instruct:free') {
            $configuredModel = 'google/gemma-4-31b-it:free';
        }
        $models = array_unique(array_filter([
            $configuredModel,
            'nvidia/nemotron-3.5-lightning:free',
            'google/gemma-4-31b-it:free',
            'google/gemma-4-26b-a4b-it:free',
            'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free',
            'baidu/ernie-5.5-flash-preview:free',
            'meta-llama/llama-3.3-70b-instruct:free',
            'deepseek/deepseek-chat:free',
        ]));

        $lastError = 'Unknown error';

        foreach ($models as $model) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'HTTP-Referer' => config('app.url', 'https://instareach.techpeakssolutions.com'),
                    'X-Title' => 'InstaReach Cold Outreach',
                    'Content-Type' => 'application/json',
                ])->timeout(30)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are an elite B2B cold email strategist. You must respond strictly with valid JSON with keys: subject, full_body, opening_hook, opportunity_angle, cta, referenced_competitor, referenced_audit_issue.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.7,
                ]);

                if (!$response->successful()) {
                    $lastError = $response->json('error.message') ?? $response->body();
                    continue;
                }

                $rawText = trim((string) $response->json('choices.0.message.content', ''));
                $decoded = json_decode($rawText, true);

                if (is_array($decoded) && isset($decoded['subject'])) {
                    if (isset($decoded['body']) && !isset($decoded['full_body'])) {
                        $decoded['full_body'] = $decoded['body'];
                    }
                    return ['success' => true, 'data' => $decoded, 'model' => "openrouter/{$model}"];
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => "OpenRouter API error: {$lastError}"];
    }

    /**
     * Call Groq Cloud API with Llama 3.3 models.
     */
    protected function callGroq(string $prompt): array
    {
        $apiKey = trim((string) SystemSetting::get('groq_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'Groq API Key is not configured in Settings. Get a free key at console.groq.com.'];
        }

        $selectedModel = trim((string) SystemSetting::get('groq_model', 'openai/gpt-oss-120b'));
        $models = array_unique(array_filter([
            $selectedModel,
            'openai/gpt-oss-120b',
            'openai/gpt-oss-20b',
            'qwen/qwen3.8-27b',
        ]));
        $lastError = 'Unknown error';

        foreach ($models as $model) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'Content-Type' => 'application/json',
                ])->timeout(30)->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are an elite B2B cold email strategist. You must respond strictly with valid JSON with keys: subject, full_body, opening_hook, opportunity_angle, cta, referenced_competitor, referenced_audit_issue.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.7,
                ]);

                if (!$response->successful()) {
                    $lastError = $response->json('error.message') ?? $response->body();
                    continue;
                }

                $rawText = trim((string) $response->json('choices.0.message.content', ''));
                $decoded = json_decode($rawText, true);

                if (is_array($decoded) && isset($decoded['subject'])) {
                    if (isset($decoded['body']) && !isset($decoded['full_body'])) {
                        $decoded['full_body'] = $decoded['body'];
                    }
                    return ['success' => true, 'data' => $decoded, 'model' => "groq/{$model}"];
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => "Groq API error: {$lastError}"];
    }

    /**
     * Call DeepSeek API with deepseek-chat.
     */
    protected function callDeepSeek(string $prompt): array
    {
        $apiKey = trim((string) SystemSetting::get('deepseek_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'DeepSeek API Key is not configured in Settings. Get a key at platform.deepseek.com.'];
        }

        $model = trim((string) SystemSetting::get('deepseek_model', 'deepseek-chat'));

        try {
            $response = Http::withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type' => 'application/json',
            ])->timeout(30)->post('https://api.deepseek.com/chat/completions', [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => 'You are an elite B2B cold email strategist. You must respond strictly with valid JSON with keys: subject, full_body, opening_hook, opportunity_angle, cta, referenced_competitor, referenced_audit_issue.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.7,
            ]);

            if (!$response->successful()) {
                $lastError = $response->json('error.message') ?? $response->body();
                return ['success' => false, 'error' => "DeepSeek API error: {$lastError}"];
            }

            $rawText = trim((string) $response->json('choices.0.message.content', ''));
            $decoded = json_decode($rawText, true);

            if (is_array($decoded) && isset($decoded['subject'])) {
                if (isset($decoded['body']) && !isset($decoded['full_body'])) {
                    $decoded['full_body'] = $decoded['body'];
                }
                return ['success' => true, 'data' => $decoded, 'model' => "deepseek/{$model}"];
            }

            return ['success' => false, 'error' => 'DeepSeek returned invalid JSON structure.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => "DeepSeek connection error: {$e->getMessage()}"];
        }
    }

    /**
     * Call Gemini API with JSON response parsing.
     */
    protected function callGemini(string $apiKey, string $prompt): array
    {
        $selectedModel = trim((string) SystemSetting::get('gemini_model', 'gemini-2.5-flash'));
        $models = array_unique(array_filter([
            $selectedModel,
            'gemini-2.5-flash',
            'gemini-2.0-flash',
            'gemini-3.5-flash',
            'gemini-flash-latest',
        ]));
        $lastError = 'Unknown error';

        foreach ($models as $model) {
            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])->timeout(25)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                    [
                        'contents' => [
                            ['parts' => [['text' => $prompt]]],
                        ],
                    ]
                );

                if (!$response->successful()) {
                    $lastError = $response->json('error.message') ?? $response->body();
                    continue;
                }

                $rawText = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                if ($rawText === '') {
                    continue;
                }

                $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $rawText);
                $decoded = json_decode(trim($cleaned), true);

                if (is_array($decoded) && isset($decoded['subject'], $decoded['full_body'])) {
                    return ['success' => true, 'data' => $decoded, 'model' => "gemini/{$model}"];
                }

                if (is_array($decoded) && isset($decoded['subject'], $decoded['body'])) {
                    $decoded['full_body'] = $decoded['body'];
                    return ['success' => true, 'data' => $decoded, 'model' => "gemini/{$model}"];
                }

                return [
                    'success' => true,
                    'data' => [
                        'subject' => 'Quick observation on {{ company }}',
                        'full_body' => $rawText,
                        'opening_hook' => null,
                        'opportunity_angle' => null,
                        'cta' => null,
                        'referenced_competitor' => null,
                        'seo_flaws_cited' => [],
                    ],
                    'model' => "gemini/{$model}",
                ];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => "Gemini API error: {$lastError}"];
    }
}
