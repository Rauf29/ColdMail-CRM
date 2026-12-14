<?php

namespace App\Services\Ai;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;

class GeminiService
{
    public function isConfigured(): bool
    {
        $provider = SystemSetting::get('ai_provider', 'gemini');
        return match ($provider) {
            'groq' => !empty(trim((string) SystemSetting::get('groq_api_key', ''))),
            'deepseek' => !empty(trim((string) SystemSetting::get('deepseek_api_key', ''))),
            'openrouter' => !empty(trim((string) SystemSetting::get('openrouter_api_key', ''))),
            default => !empty(trim((string) SystemSetting::get('gemini_api_key', ''))),
        };
    }

    public function generateColdEmail(string $offer, string $audience, string $tone = 'concise', array $variables = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'AI is not configured. Add your API key in Settings.',
            ];
        }

        $varList = !empty($variables) ? implode(', ', array_map(fn ($v) => '{{ ' . $v . ' }}', $variables)) : '{{ first_name }}, {{ company }}';

        $prompt = <<<PROMPT
You are an expert B2B cold email copywriter. Write ONE high-converting, natural-sounding cold email.
Rules:
- Keep body under 95 words, plain text, no hype or spammy words (no "free", "guaranteed", "act now").
- Use spintax for greetings or phrases like {Hi|Hey|Hello}.
- Use available personalization variables naturally where appropriate: {$varList}.
- End with a soft, low-friction CTA question.
- Tone: {$tone}
- Offer/Service: {$offer}
- Target Audience: {$audience}

Respond strictly in valid JSON with keys "subject" and "body" (no markdown fences).
PROMPT;

        return $this->callActiveAi($prompt, true);
    }

    public function suggestReply(string $incomingSubject, string $incomingBody, string $goal = 'Book a quick 10-min intro call'): array
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'AI is not configured. Add your API key in Settings.',
            ];
        }

        $prompt = <<<PROMPT
You are replying to a prospect who responded to our cold outreach email.
Goal: {$goal}
Original Subject: {$incomingSubject}
Prospect's Message:
{$incomingBody}

Write a natural, polite, and persuasive response under 60 words that directly addresses what they said and moves toward the goal.
Plain text only, no subject line, no placeholders.
PROMPT;

        return $this->callActiveAi($prompt, false);
    }

    protected function callActiveAi(string $prompt, bool $expectJson): array
    {
        $provider = SystemSetting::get('ai_provider', 'gemini');

        if ($provider === 'groq') {
            return $this->callGroq($prompt, $expectJson);
        }

        if ($provider === 'deepseek') {
            return $this->callDeepSeek($prompt, $expectJson);
        }

        if ($provider === 'openrouter') {
            return $this->callOpenRouter($prompt, $expectJson);
        }

        $apiKey = trim((string) SystemSetting::get('gemini_api_key', ''));
        return $this->callGemini($apiKey, $prompt, $expectJson);
    }

    protected function callOpenRouter(string $prompt, bool $expectJson): array
    {
        $apiKey = trim((string) SystemSetting::get('openrouter_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'OpenRouter API Key is not configured in Settings.'];
        }

        $model = trim((string) SystemSetting::get('openrouter_model', 'google/gemma-4-31b-it:free'));
        if ($model === 'meta-llama/llama-3.3-70b-instruct:free') {
            $model = 'google/gemma-4-31b-it:free';
        }

        try {
            $payload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $expectJson ? 'You are an expert copywriter. Respond strictly in valid JSON with keys "subject" and "body".' : 'You are an expert copywriter.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.7,
            ];
            if ($expectJson) {
                $payload['response_format'] = ['type' => 'json_object'];
            }

            $response = Http::withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'HTTP-Referer' => config('app.url', 'https://instareach.techpeakssolutions.com'),
                'X-Title' => 'InstaReach Cold Outreach',
                'Content-Type' => 'application/json',
            ])->timeout(30)->post('https://openrouter.ai/api/v1/chat/completions', $payload);

            if (!$response->successful()) {
                return ['success' => false, 'error' => 'OpenRouter API error: ' . ($response->json('error.message') ?? $response->body())];
            }

            $text = trim((string) $response->json('choices.0.message.content', ''));
            if ($expectJson) {
                $decoded = json_decode($text, true);
                if (is_array($decoded) && isset($decoded['subject'], $decoded['body'])) {
                    return ['success' => true, 'subject' => $decoded['subject'], 'body' => $decoded['body']];
                }
                return ['success' => true, 'subject' => 'Quick question for {{ company }}', 'body' => $text];
            }

            return ['success' => true, 'reply' => $text];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'OpenRouter connection error: ' . $e->getMessage()];
        }
    }

    protected function callGroq(string $prompt, bool $expectJson): array
    {
        $apiKey = trim((string) SystemSetting::get('groq_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'Groq API Key is not configured in Settings.'];
        }

        $selectedModel = trim((string) SystemSetting::get('groq_model', 'openai/gpt-oss-120b'));
        $models = array_unique(array_filter([
            $selectedModel,
            'openai/gpt-oss-120b',
            'openai/gpt-oss-20b',
            'qwen/qwen3.8-27b',
            'llama-3.3-70b-versatile',
            'llama-3.1-8b-instant',
        ]));
        $lastError = 'Unknown Groq error';

        foreach ($models as $model) {
            try {
                $payload = [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $expectJson ? 'You are an expert copywriter. Respond strictly in valid JSON with keys "subject" and "body".' : 'You are an expert copywriter.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.7,
                ];
                if ($expectJson) {
                    $payload['response_format'] = ['type' => 'json_object'];
                }

                $response = Http::withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'Content-Type' => 'application/json',
                ])->timeout(25)->post('https://api.groq.com/openai/v1/chat/completions', $payload);

                if (!$response->successful()) {
                    $lastError = $response->json('error.message') ?? $response->body();
                    continue;
                }

                $text = trim((string) $response->json('choices.0.message.content', ''));
                if ($expectJson) {
                    $decoded = json_decode($text, true);
                    if (is_array($decoded) && isset($decoded['subject'], $decoded['body'])) {
                        return ['success' => true, 'subject' => $decoded['subject'], 'body' => $decoded['body']];
                    }
                    return ['success' => true, 'subject' => 'Quick question for {{ company }}', 'body' => $text];
                }

                return ['success' => true, 'reply' => $text];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => 'Groq API error: ' . $lastError];
    }

    protected function callDeepSeek(string $prompt, bool $expectJson): array
    {
        $apiKey = trim((string) SystemSetting::get('deepseek_api_key', ''));
        if (empty($apiKey)) {
            return ['success' => false, 'error' => 'DeepSeek API Key is not configured in Settings.'];
        }

        $model = trim((string) SystemSetting::get('deepseek_model', 'deepseek-chat'));

        try {
            $payload = [
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $expectJson ? 'You are an expert copywriter. Respond strictly in valid JSON with keys "subject" and "body".' : 'You are an expert copywriter.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.7,
            ];
            if ($expectJson) {
                $payload['response_format'] = ['type' => 'json_object'];
            }

            $response = Http::withHeaders([
                'Authorization' => "Bearer {$apiKey}",
                'Content-Type' => 'application/json',
            ])->timeout(25)->post('https://api.deepseek.com/chat/completions', $payload);

            if (!$response->successful()) {
                return ['success' => false, 'error' => 'DeepSeek API error: ' . ($response->json('error.message') ?? $response->body())];
            }

            $text = trim((string) $response->json('choices.0.message.content', ''));
            if ($expectJson) {
                $decoded = json_decode($text, true);
                if (is_array($decoded) && isset($decoded['subject'], $decoded['body'])) {
                    return ['success' => true, 'subject' => $decoded['subject'], 'body' => $decoded['body']];
                }
                return ['success' => true, 'subject' => 'Quick question for {{ company }}', 'body' => $text];
            }

            return ['success' => true, 'reply' => $text];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'DeepSeek connection error: ' . $e->getMessage()];
        }
    }
    public function classifyReply(string $subject, string $body): string
    {
        $heuristic = $this->heuristicClassifyReply($subject, $body);
        if (!$this->isConfigured()) {
            return $heuristic;
        }

        $prompt = <<<PROMPT
Classify this cold-email reply into EXACTLY ONE label from:
interested, not_interested, out_of_office, unsubscribe, wrong_person, other

Subject: {$subject}
Body: {$body}

Respond with ONLY the single lowercase label word.
PROMPT;

        $res = $this->callActiveAi($prompt, false);
        if (!$res['success']) {
            return $heuristic;
        }

        $label = strtolower(trim(preg_replace('/[^a-z_]/', '', $res['reply'] ?? '')));
        $allowed = ['interested', 'not_interested', 'out_of_office', 'unsubscribe', 'wrong_person', 'other'];
        return in_array($label, $allowed, true) ? $label : $heuristic;
    }

    protected function heuristicClassifyReply(string $subject, string $body): string
    {
        $text = strtolower($subject . ' ' . $body);
        if (str_contains($text, 'out of office') || str_contains($text, 'vacation') || str_contains($text, 'on leave')) {
            return 'out_of_office';
        }
        if (str_contains($text, 'unsubscribe') || str_contains($text, 'remove me') || str_contains($text, 'stop emailing')) {
            return 'unsubscribe';
        }
        if (str_contains($text, 'wrong person') || str_contains($text, 'no longer with')) {
            return 'wrong_person';
        }
        if (str_contains($text, 'not interested') || str_contains($text, 'no thanks') || str_contains($text, 'pass for now')) {
            return 'not_interested';
        }
        if (preg_match('/\b(interested|yes|sure|schedule|call|demo|price|pricing|more info|tell me more|sounds good|tuesday|monday|wednesday)\b/i', $text)) {
            return 'interested';
        }
        return 'other';
    }

    protected function callGemini(string $apiKey, string $prompt, bool $expectJson): array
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

                $text = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                if ($text === '') {
                    continue;
                }

                if ($expectJson) {
                    $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $text);
                    $decoded = json_decode(trim($cleaned), true);
                    if (is_array($decoded) && isset($decoded['subject'], $decoded['body'])) {
                        return [
                            'success' => true,
                            'subject' => $decoded['subject'],
                            'body' => $decoded['body'],
                        ];
                    }
                    return ['success' => true, 'subject' => 'Quick question for {{ company }}', 'body' => $text];
                }

                return ['success' => true, 'reply' => $text];
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
        }

        return ['success' => false, 'error' => 'Gemini API error: ' . $lastError];
    }
}
