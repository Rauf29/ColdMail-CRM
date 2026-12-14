<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use App\Services\Notifications\AlertService;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $telegramToken = SystemSetting::get('telegram_bot_token', '');
        $telegramChatId = SystemSetting::get('telegram_chat_id', '');
        $discordWebhook = SystemSetting::get('discord_webhook_url', '');
        $bounceThreshold = SystemSetting::get('bounce_threshold_percent', '4.0');
        $aiProvider = SystemSetting::get('ai_provider', 'gemini');
        $geminiApiKey = SystemSetting::get('gemini_api_key', '');
        $geminiModel = SystemSetting::get('gemini_model', 'gemini-2.5-flash');
        $groqApiKey = SystemSetting::get('groq_api_key', '');
        $groqModel = SystemSetting::get('groq_model', 'openai/gpt-oss-120b');
        $deepseekApiKey = SystemSetting::get('deepseek_api_key', '');
        $deepseekModel = SystemSetting::get('deepseek_model', 'deepseek-chat');
        $openrouterApiKey = SystemSetting::get('openrouter_api_key', '');
        $openrouterModel = SystemSetting::get('openrouter_model', 'google/gemma-4-31b-it:free');
        if ($openrouterModel === 'meta-llama/llama-3.3-70b-instruct:free') {
            $openrouterModel = 'google/gemma-4-31b-it:free';
            SystemSetting::set('openrouter_model', $openrouterModel);
        }
        $openrouterFreeModels = $this->getOpenRouterFreeModels();
        $killSwitchActive = SystemSetting::isKillSwitchActive();

        return view('settings.index', compact(
            'telegramToken',
            'telegramChatId',
            'discordWebhook',
            'bounceThreshold',
            'aiProvider',
            'geminiApiKey',
            'geminiModel',
            'groqApiKey',
            'groqModel',
            'deepseekApiKey',
            'deepseekModel',
            'openrouterApiKey',
            'openrouterModel',
            'openrouterFreeModels',
            'killSwitchActive'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'telegram_bot_token' => ['nullable', 'string'],
            'telegram_chat_id' => ['nullable', 'string'],
            'discord_webhook_url' => ['nullable', 'url'],
            'bounce_threshold_percent' => ['required', 'numeric', 'min:1', 'max:20'],
            'ai_provider' => ['required', 'string', 'in:gemini,groq,deepseek,openrouter'],
            'gemini_api_key' => ['nullable', 'string', 'max:255'],
            'gemini_model' => ['nullable', 'string', 'max:255'],
            'groq_api_key' => ['nullable', 'string', 'max:255'],
            'groq_model' => ['nullable', 'string', 'max:255'],
            'deepseek_api_key' => ['nullable', 'string', 'max:255'],
            'deepseek_model' => ['nullable', 'string', 'max:255'],
            'openrouter_api_key' => ['nullable', 'string', 'max:255'],
            'openrouter_model' => ['nullable', 'string', 'max:255'],
        ]);

        SystemSetting::set('telegram_bot_token', $validated['telegram_bot_token'] ?? '', 'string');
        SystemSetting::set('telegram_chat_id', $validated['telegram_chat_id'] ?? '', 'string');
        SystemSetting::set('discord_webhook_url', $validated['discord_webhook_url'] ?? '', 'string');
        SystemSetting::set('bounce_threshold_percent', $validated['bounce_threshold_percent'], 'string');
        SystemSetting::set('ai_provider', $validated['ai_provider'], 'string');
        SystemSetting::set('gemini_api_key', trim((string) ($validated['gemini_api_key'] ?? '')), 'string');
        SystemSetting::set('gemini_model', trim((string) ($validated['gemini_model'] ?? 'gemini-2.5-flash')), 'string');
        SystemSetting::set('groq_api_key', trim((string) ($validated['groq_api_key'] ?? '')), 'string');
        SystemSetting::set('groq_model', trim((string) ($validated['groq_model'] ?? 'openai/gpt-oss-120b')), 'string');
        SystemSetting::set('deepseek_api_key', trim((string) ($validated['deepseek_api_key'] ?? '')), 'string');
        SystemSetting::set('deepseek_model', trim((string) ($validated['deepseek_model'] ?? 'deepseek-chat')), 'string');
        SystemSetting::set('openrouter_api_key', trim((string) ($validated['openrouter_api_key'] ?? '')), 'string');
        SystemSetting::set('openrouter_model', trim((string) ($validated['openrouter_model'] ?? 'google/gemma-4-31b-it:free')), 'string');

        return back()->with('status', 'Settings updated successfully.');
    }

    public function testNotification(AlertService $alertService)
    {
        $res = $alertService->sendAlert(
            'Test Notification',
            'This is a test notification from your Laravel Email Outreach platform. Everything is configured and working perfectly!',
            'info'
        );

        $parts = [];
        if ($res['telegram']) $parts[] = 'Telegram: Sent';
        if ($res['discord']) $parts[] = 'Discord: Sent';

        if (empty($parts)) {
            return back()->with('error', 'Notification test failed. Please verify your Telegram Bot Token/Chat ID or Discord Webhook URL.');
        }

        return back()->with('status', 'Test notification dispatched! (' . implode(', ', $parts) . ')');
    }

    /**
     * Test and verify the active AI Engine API key (Gemini, Groq, DeepSeek, OpenRouter) with a live ping.
     */
    public function testGemini(Request $request)
    {
        $provider = $request->input('ai_provider', SystemSetting::get('ai_provider', 'gemini'));
        if (in_array($provider, ['gemini', 'groq', 'deepseek', 'openrouter'], true)) {
            SystemSetting::set('ai_provider', $provider, 'string');
        }

        if ($provider === 'groq') {
            $apiKey = trim((string) SystemSetting::get('groq_api_key', ''));
            if (empty($apiKey)) {
                return back()->with('error', 'Groq API Key is not configured yet. Please enter and save your Groq API key first.');
            }

            $selectedModel = trim((string) SystemSetting::get('groq_model', 'openai/gpt-oss-120b'));
            $groqModels = array_unique(array_filter([
                $selectedModel,
                'openai/gpt-oss-120b',
                'openai/gpt-oss-20b',
                'qwen/qwen3.8-27b',
                'llama-3.3-70b-versatile',
                'llama-3.1-8b-instant',
            ]));
            $lastErr = 'Unknown Groq error';

            foreach ($groqModels as $gModel) {
                try {
                    $response = \Illuminate\Support\Facades\Http::withHeaders([
                        'Authorization' => "Bearer {$apiKey}",
                        'Content-Type' => 'application/json',
                    ])->timeout(20)->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model' => $gModel,
                        'messages' => [
                            ['role' => 'user', 'content' => 'Reply with only: "Groq connection successful!"'],
                        ],
                        'max_tokens' => 80,
                    ]);

                    if ($response->successful()) {
                        $reply = $response->json('choices.0.message.content') ?? 'Success';
                        return back()->with('status', "🎉 Groq Cloud AI ({$gModel} @ ~500 t/s) is verified & working perfectly! — Response: \"" . trim($reply) . '"');
                    }

                    $lastErr = $response->json('error.message') ?? $response->body();
                } catch (\Throwable $e) {
                    $lastErr = $e->getMessage();
                }
            }

            return back()->with('error', '❌ Groq API verification failed: ' . $lastErr);
        }

        if ($provider === 'deepseek') {
            $apiKey = trim((string) SystemSetting::get('deepseek_api_key', ''));
            $model = trim((string) SystemSetting::get('deepseek_model', 'deepseek-chat'));
            if (empty($apiKey)) {
                return back()->with('error', 'DeepSeek API Key is not configured yet. Please enter and save your DeepSeek API key first.');
            }

            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'Content-Type' => 'application/json',
                ])->timeout(20)->post('https://api.deepseek.com/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'user', 'content' => 'Reply with only: "DeepSeek connection successful!"'],
                    ],
                    'max_tokens' => 20,
                ]);

                if ($response->successful()) {
                    $reply = $response->json('choices.0.message.content') ?? 'Success';
                    return back()->with('status', "🎉 DeepSeek AI ({$model}) is verified & working perfectly! — Response: \"" . trim($reply) . '"');
                }

                $errMsg = $response->json('error.message') ?? $response->body();
                return back()->with('error', '❌ DeepSeek API verification failed: ' . $errMsg);
            } catch (\Throwable $e) {
                return back()->with('error', '❌ DeepSeek connection notice: ' . $e->getMessage());
            }
        }

        if ($provider === 'openrouter') {
            $apiKey = trim((string) SystemSetting::get('openrouter_api_key', ''));
            $model = trim((string) SystemSetting::get('openrouter_model', 'google/gemma-4-31b-it:free'));
            if ($model === 'meta-llama/llama-3.3-70b-instruct:free') {
                $model = 'google/gemma-4-31b-it:free';
            }
            if (empty($apiKey)) {
                return back()->with('error', 'OpenRouter API Key is not configured yet. Please enter and save your OpenRouter API key first.');
            }

            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'Authorization' => "Bearer {$apiKey}",
                    'HTTP-Referer' => config('app.url', 'https://instareach.techpeakssolutions.com'),
                    'X-Title' => 'InstaReach Cold Outreach',
                    'Content-Type' => 'application/json',
                ])->timeout(25)->post('https://openrouter.ai/api/v1/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'user', 'content' => 'Reply with only: "OpenRouter connection successful!"'],
                    ],
                    'max_tokens' => 80,
                ]);

                if ($response->successful()) {
                    $reply = $response->json('choices.0.message.content') ?? $response->json('choices.0.message.reasoning') ?? 'Success';
                    if (is_string($reply) && strlen($reply) > 50) {
                        $reply = 'Verified & Ready';
                    }
                    return back()->with('status', "🎉 OpenRouter AI ({$model}) is verified & working perfectly! — Response: \"" . trim($reply) . '"');
                }

                $rawErr = (string) ($response->json('error.metadata.raw') ?? $response->json('error.message') ?? $response->body());
                if (str_contains($rawErr, 'rate-limited') || $response->status() === 429) {
                    return back()->with('error', "⏳ এই মডেলটি ({$model}) ওপেনরাউটারের ফ্রি পুলে সাময়িক ট্রাফিক জ্যামে (Rate-Limited Upstream)। অনুগ্রহ করে ড্রপডাউন থেকে 'NVIDIA: Nemotron 3.5 Lightning (free)' সিলেক্ট করে সেভ করুন (এটি এখন লাইভ ও ফুল একটিভ আছে)।");
                }

                return back()->with('error', '❌ OpenRouter API verification failed: ' . $rawErr);
            } catch (\Throwable $e) {
                return back()->with('error', '❌ OpenRouter connection notice: ' . $e->getMessage());
            }
        }

        // Default: Google Gemini
        $apiKey = trim((string) SystemSetting::get('gemini_api_key', ''));
        if (empty($apiKey)) {
            return back()->with('error', 'Gemini API Key is not configured yet. Please enter and save an API key first.');
        }

        $selectedModel = trim((string) SystemSetting::get('gemini_model', 'gemini-2.5-flash'));
        $geminiModels = array_unique(array_filter([
            $selectedModel,
            'gemini-2.5-flash',
            'gemini-2.0-flash',
            'gemini-3.5-flash',
            'gemini-flash-latest',
        ]));
        $lastErr = 'Unknown Gemini error';

        foreach ($geminiModels as $gModel) {
            try {
                $response = \Illuminate\Support\Facades\Http::withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])->timeout(25)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent",
                    [
                        'contents' => [
                            ['parts' => [['text' => 'Reply with only: "Gemini connection successful!"']]],
                        ],
                    ]
                );

                if ($response->successful()) {
                    $reply = $response->json('candidates.0.content.parts.0.text') ?? 'Success';
                    return back()->with('status', "🎉 Gemini AI ({$gModel}) is verified & working perfectly! — Response: \"" . trim($reply) . '"');
                }

                $errMsg = $response->json('error.message') ?? $response->body();
                if (str_contains($errMsg, 'high demand')) {
                    return back()->with('error', '⏳ Google Free Tier-এ সাময়িক ট্রাফিক স্পাইক (High Demand)। অনুগ্রহ করে কয়েক সেকেন্ড পর আবার চাপুন।');
                }
                $lastErr = $errMsg;
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
            }
        }

        return back()->with('error', '❌ Gemini API verification failed: ' . $lastErr);
    }

    /**
     * 1-Click Flush Application Cache, Config, Routes & Views.
     */
    public function clearCache(Request $request)
    {
        try {
            // Safely clear application data cache
            \Illuminate\Support\Facades\Cache::flush();

            // Safely clear compiled blade views
            \Illuminate\Support\Facades\Artisan::call('view:clear');

            $msg = '⚡ Application cache and compiled views cleared successfully!';

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                ]);
            }

            return back()->with('status', $msg);
        } catch (\Throwable $e) {
            $errMsg = 'Cache clear failed: ' . $e->getMessage();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'error' => $errMsg,
                ], 500);
            }

            return back()->with('error', $errMsg);
        }
    }

    /**
     * Get active free OpenRouter models (cached 10 min, live fetch with fallback).
     */
    public function getOpenRouterFreeModels()
    {
        $models = \Illuminate\Support\Facades\Cache::remember('openrouter_free_models_list', 600, function () {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(6)->get('https://openrouter.ai/api/v1/models');
                if ($response->successful()) {
                    $all = $response->json('data') ?? [];
                    $free = [];
                    foreach ($all as $m) {
                        if (str_ends_with($m['id'] ?? '', ':free')) {
                            $free[] = [
                                'id' => $m['id'],
                                'name' => $m['name'] ?? $m['id'],
                            ];
                        }
                    }
                    if (!empty($free)) {
                        return $free;
                    }
                }
            } catch (\Throwable $e) {
                // Fallback to verified free models below
            }

            return [
                ['id' => 'google/gemma-4-31b-it:free', 'name' => 'Google: Gemma 4 31B (free)'],
                ['id' => 'google/gemma-4-26b-a4b-it:free', 'name' => 'Google: Gemma 4 26B (free)'],
                ['id' => 'nvidia/nemotron-3.5-lightning:free', 'name' => 'NVIDIA: Nemotron 3.5 Lightning (free)'],
                ['id' => 'baidu/ernie-5.5-flash-preview:free', 'name' => 'Baidu: ERNIE-5.5-Flash-Preview (free)'],
                ['id' => 'inclusionai/ling-3.2-flash:free', 'name' => 'inclusionAI: Ling 3.2 Flash (free)'],
            ];
        });

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['models' => $models]);
        }

        return $models;
    }
}
