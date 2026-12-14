@extends('layouts.app')

@section('content')
<div class="max-w-3xl mx-auto space-y-7" x-data="{ activeProvider: '{{ $aiProvider ?? 'gemini' }}' }">
    <!-- Header -->
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm">
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">System Settings & Live Alerts</h1>
        <p class="text-slate-400 text-xs sm:text-sm mt-1">Configure dual notification webhooks (Telegram Bot & Discord), deliverability thresholds, and multi-model AI.</p>
    </div>

    <!-- Settings Form -->
    <form action="{{ route('settings.update') }}" method="POST" class="space-y-6">
        @csrf

        <!-- Telegram Bot Settings Card -->
        <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
            <div class="flex items-center space-x-2 border-b border-slate-800/80 pb-3">
                <div class="w-7 h-7 rounded-lg bg-sky-500/10 text-sky-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-white tracking-tight">Telegram Bot Notifications</h2>
            </div>
            <p class="text-xs text-slate-400">Receive instant push alerts on your mobile phone whenever a prospect replies or a mailbox is flagged.</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Telegram Bot Token</label>
                    <input type="text" name="telegram_bot_token" value="{{ $telegramToken }}" placeholder="e.g. 123456789:ABCdefGHI..."
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Telegram Chat ID</label>
                    <input type="text" name="telegram_chat_id" value="{{ $telegramChatId }}" placeholder="e.g. 987654321"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
                </div>
            </div>
        </div>

        <!-- Discord Webhook Settings Card -->
        <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
            <div class="flex items-center space-x-2 border-b border-slate-800/80 pb-3">
                <div class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z" />
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-white tracking-tight">Discord Webhook Alerts</h2>
            </div>
            <p class="text-xs text-slate-400">Dispatch formatted outreach notifications with color-coded severity to your private Discord server channel.</p>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">Discord Webhook URL</label>
                <input type="url" name="discord_webhook_url" value="{{ $discordWebhook }}" placeholder="https://discord.com/api/webhooks/..."
                    class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
            </div>
        </div>

        <!-- Deliverability Rules -->
        <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
            <div class="flex items-center space-x-2 border-b border-slate-800/80 pb-3">
                <div class="w-7 h-7 rounded-lg bg-emerald-500/10 text-emerald-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                    </svg>
                </div>
                <h2 class="text-sm font-bold text-white tracking-tight">Deliverability & Reputation Guard</h2>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">Bounce Rate Auto-Pause Ceiling (%)</label>
                <input type="number" step="0.1" min="1" max="20" name="bounce_threshold_percent" value="{{ $bounceThreshold }}" required
                    class="w-40 bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
                <span class="text-xs text-slate-500 block mt-1.5">If bounce rate exceeds this percentage, campaigns auto-pause to prevent mailbox suspension.</span>
            </div>
        </div>

        <!-- Multi-Provider AI Copywriter Engine (Gemini / Groq / DeepSeek / OpenRouter) -->
        <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-5 shadow-sm">
            <div class="flex items-center space-x-2 border-b border-slate-800/80 pb-3">
                <div class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                </div>
                <div>
                    <h2 class="text-sm font-bold text-white tracking-tight">AI Copywriter Engine (Multi-Model Support)</h2>
                    <p class="text-[11px] text-slate-400">Power 1-to-1 AI Personalization and Sequence Writing with your choice of AI provider.</p>
                </div>
            </div>

            <!-- Provider Selection Grid -->
            <div>
                <label class="block text-xs font-semibold text-slate-300 mb-2.5">Select Active AI Provider</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <!-- Google Gemini -->
                    <label @click="activeProvider = 'gemini'" class="relative flex flex-col justify-between p-3.5 rounded-xl border cursor-pointer transition select-none min-h-[112px]"
                        :class="activeProvider === 'gemini' ? 'bg-violet-600/15 border-violet-500 ring-1 ring-violet-500/50 shadow-sm' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-white flex items-center gap-1.5 truncate">
                                    <span class="w-2 h-2 rounded-full bg-violet-400 shrink-0"></span>
                                    <span>Google Gemini</span>
                                </span>
                                <input type="radio" name="ai_provider" value="gemini" x-model="activeProvider" class="text-violet-600 focus:ring-0 shrink-0 ml-1">
                            </div>
                            <div class="mb-1.5">
                                <span class="inline-block text-[9px] font-mono px-1.5 py-0.5 rounded bg-violet-500/20 text-violet-300 border border-violet-500/30 font-semibold">Official Free Tier</span>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 leading-snug">Gemini 3.5 Flash. Official Google free tier & pay-as-you-go.</p>
                    </label>

                    <!-- Groq Cloud -->
                    <label @click="activeProvider = 'groq'" class="relative flex flex-col justify-between p-3.5 rounded-xl border cursor-pointer transition select-none min-h-[112px]"
                        :class="activeProvider === 'groq' ? 'bg-emerald-600/15 border-emerald-500 ring-1 ring-emerald-500/50 shadow-sm' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-white flex items-center gap-1.5 truncate">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400 shrink-0"></span>
                                    <span>Groq Cloud</span>
                                </span>
                                <input type="radio" name="ai_provider" value="groq" x-model="activeProvider" class="text-emerald-500 focus:ring-0 shrink-0 ml-1">
                            </div>
                            <div class="mb-1.5">
                                <span class="inline-block text-[9px] font-mono px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 font-semibold">100% Free High-Volume</span>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 leading-snug">OpenAI GPT-OSS 120B / Llama. 500 t/s blazing speed with generous free tier.</p>
                    </label>

                    <!-- DeepSeek -->
                    <label @click="activeProvider = 'deepseek'" class="relative flex flex-col justify-between p-3.5 rounded-xl border cursor-pointer transition select-none min-h-[112px]"
                        :class="activeProvider === 'deepseek' ? 'bg-sky-600/15 border-sky-500 ring-1 ring-sky-500/50 shadow-sm' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-white flex items-center gap-1.5 truncate">
                                    <span class="w-2 h-2 rounded-full bg-sky-400 shrink-0"></span>
                                    <span>DeepSeek AI</span>
                                </span>
                                <input type="radio" name="ai_provider" value="deepseek" x-model="activeProvider" class="text-sky-500 focus:ring-0 shrink-0 ml-1">
                            </div>
                            <div class="mb-1.5">
                                <span class="inline-block text-[9px] font-mono px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-300 border border-sky-500/30 font-semibold">Ultra-Low Cost</span>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 leading-snug">DeepSeek V3 / R1. High conversion quality for ~$0.0001 per email.</p>
                    </label>

                    <!-- OpenRouter -->
                    <label @click="activeProvider = 'openrouter'" class="relative flex flex-col justify-between p-3.5 rounded-xl border cursor-pointer transition select-none min-h-[112px]"
                        :class="activeProvider === 'openrouter' ? 'bg-amber-600/15 border-amber-500 ring-1 ring-amber-500/50 shadow-sm' : 'bg-slate-950/60 border-slate-800 hover:border-slate-700'">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-bold text-white flex items-center gap-1.5 truncate">
                                    <span class="w-2 h-2 rounded-full bg-amber-400 shrink-0"></span>
                                    <span>OpenRouter</span>
                                </span>
                                <input type="radio" name="ai_provider" value="openrouter" x-model="activeProvider" class="text-amber-500 focus:ring-0 shrink-0 ml-1">
                            </div>
                            <div class="mb-1.5">
                                <span class="inline-block text-[9px] font-mono px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 font-semibold">1 Key • 100+ Models</span>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 leading-snug">Llama 3 Free, DeepSeek Free, Cohere Command, Claude & GPT-4o.</p>
                    </label>
                </div>
            </div>

            <!-- Provider API Key Inputs -->
            <div class="space-y-4 pt-2">
                <!-- Gemini Key & Model -->
                <div x-show="activeProvider === 'gemini'" class="space-y-3" x-data="{
                    geminiModel: '{{ $geminiModel ?? 'gemini-2.5-flash' }}',
                    customGemini: '{{ $geminiModel ?? '' }}',
                    isCustom: false,
                    init() {
                        const presets = ['gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-3.5-flash', 'gemini-1.5-pro', 'gemini-2.5-pro'];
                        if (!presets.includes(this.geminiModel) && this.geminiModel !== '') {
                            this.isCustom = true;
                            this.customGemini = this.geminiModel;
                        }
                    },
                    changeModel(val) {
                        if (val === 'CUSTOM') {
                            this.isCustom = true;
                            if (!this.customGemini) {
                                this.customGemini = this.geminiModel;
                            }
                        } else {
                            this.isCustom = false;
                            this.geminiModel = val;
                        }
                    }
                }">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-violet-300">Google Gemini API Key</label>
                            <a href="https://aistudio.google.com/apikey" target="_blank" class="text-indigo-400 hover:text-indigo-300 underline text-[11px]">Get Gemini Key from Google AI Studio &rarr;</a>
                        </div>
                        <input type="password" name="gemini_api_key" value="{{ $geminiApiKey ?? '' }}" placeholder="AIzaSy..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-violet-500/40 focus:border-violet-500 font-mono transition">
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-slate-300">Select Gemini Model</label>
                            <span class="text-[10px] text-violet-400 font-mono">Official Free Tier</span>
                        </div>
                        <select @change="changeModel($event.target.value)"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-violet-500/40 focus:border-violet-500 font-medium transition cursor-pointer">
                            <option value="gemini-2.5-flash" :selected="geminiModel === 'gemini-2.5-flash' && !isCustom">Gemini 2.5 Flash (Recommended • Fast & High Accuracy)</option>
                            <option value="gemini-2.0-flash" :selected="geminiModel === 'gemini-2.0-flash' && !isCustom">Gemini 2.0 Flash (Fast Official Free Tier)</option>
                            <option value="gemini-3.5-flash" :selected="geminiModel === 'gemini-3.5-flash' && !isCustom">Gemini 3.5 Flash (Next-Gen Preview)</option>
                            <option value="gemini-1.5-pro" :selected="geminiModel === 'gemini-1.5-pro' && !isCustom">Gemini 1.5 Pro (Deep Reasoning & Long Context)</option>
                            <option value="gemini-2.5-pro" :selected="geminiModel === 'gemini-2.5-pro' && !isCustom">Gemini 2.5 Pro (Advanced Flagship)</option>
                            <option value="CUSTOM" :selected="isCustom">✏️ Enter Custom Model Identifier...</option>
                        </select>
                        <div x-show="isCustom" x-transition class="pt-1.5">
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">Custom Gemini Model</label>
                            <input type="text" x-model="customGemini" placeholder="e.g. gemini-2.5-flash-lite"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-violet-500/40 font-mono">
                        </div>
                        <input type="hidden" name="gemini_model" :value="isCustom ? customGemini : geminiModel">
                    </div>
                </div>

                <!-- Groq Key & Model -->
                <div x-show="activeProvider === 'groq'" class="space-y-3" x-data="{
                    groqModel: '{{ $groqModel ?? 'openai/gpt-oss-120b' }}',
                    customGroq: '{{ $groqModel ?? '' }}',
                    isCustom: false,
                    init() {
                        const presets = ['openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'qwen/qwen3.8-27b', 'llama-3.3-70b-versatile', 'llama-3.1-8b-instant'];
                        if (!presets.includes(this.groqModel) && this.groqModel !== '') {
                            this.isCustom = true;
                            this.customGroq = this.groqModel;
                        }
                    },
                    changeModel(val) {
                        if (val === 'CUSTOM') {
                            this.isCustom = true;
                            if (!this.customGroq) {
                                this.customGroq = this.groqModel;
                            }
                        } else {
                            this.isCustom = false;
                            this.groqModel = val;
                        }
                    }
                }">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-emerald-300">Groq Cloud API Key (Free)</label>
                            <a href="https://console.groq.com/keys" target="_blank" class="text-emerald-400 hover:text-emerald-300 underline text-[11px]">Get Free Groq Key from console.groq.com &rarr;</a>
                        </div>
                        <input type="password" name="groq_api_key" value="{{ $groqApiKey ?? '' }}" placeholder="gsk_..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500 font-mono transition">
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-slate-300">Select Groq Model</label>
                            <span class="text-[10px] text-emerald-400 font-mono">100% Free Daily Quota</span>
                        </div>
                        <select @change="changeModel($event.target.value)"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500 font-medium transition cursor-pointer">
                            <option value="openai/gpt-oss-120b" :selected="groqModel === 'openai/gpt-oss-120b' && !isCustom">OpenAI: GPT-OSS 120B (Recommended • ~500 tokens/sec • Free)</option>
                            <option value="openai/gpt-oss-20b" :selected="groqModel === 'openai/gpt-oss-20b' && !isCustom">OpenAI: GPT-OSS 20B (Ultra-Fast • ~1,000 tokens/sec • Free)</option>
                            <option value="qwen/qwen3.8-27b" :selected="groqModel === 'qwen/qwen3.8-27b' && !isCustom">Qwen: Qwen 3.8 27B (High-Precision Multilingual • ~450 t/s)</option>
                            <option value="llama-3.3-70b-versatile" :selected="groqModel === 'llama-3.3-70b-versatile' && !isCustom">Meta: Llama 3.3 70B (Enterprise Plan)</option>
                            <option value="llama-3.1-8b-instant" :selected="groqModel === 'llama-3.1-8b-instant' && !isCustom">Meta: Llama 3.1 8B Instant</option>
                            <option value="CUSTOM" :selected="isCustom">✏️ Enter Custom Model Identifier...</option>
                        </select>
                        <div x-show="isCustom" x-transition class="pt-1.5">
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">Custom Groq Model</label>
                            <input type="text" x-model="customGroq" placeholder="e.g. mixtral-8x7b-32768"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-emerald-500/40 font-mono">
                        </div>
                        <input type="hidden" name="groq_model" :value="isCustom ? customGroq : groqModel">
                    </div>
                </div>

                <!-- DeepSeek Key & Model -->
                <div x-show="activeProvider === 'deepseek'" class="space-y-3" x-data="{
                    deepseekModel: '{{ $deepseekModel ?? 'deepseek-chat' }}',
                    customDeepseek: '{{ $deepseekModel ?? '' }}',
                    isCustom: false,
                    init() {
                        const presets = ['deepseek-chat', 'deepseek-reasoner'];
                        if (!presets.includes(this.deepseekModel) && this.deepseekModel !== '') {
                            this.isCustom = true;
                            this.customDeepseek = this.deepseekModel;
                        }
                    },
                    changeModel(val) {
                        if (val === 'CUSTOM') {
                            this.isCustom = true;
                            if (!this.customDeepseek) {
                                this.customDeepseek = this.deepseekModel;
                            }
                        } else {
                            this.isCustom = false;
                            this.deepseekModel = val;
                        }
                    }
                }">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-sky-300">DeepSeek API Key</label>
                            <a href="https://platform.deepseek.com/api_keys" target="_blank" class="text-sky-400 hover:text-sky-300 underline text-[11px]">Get DeepSeek Key from platform.deepseek.com &rarr;</a>
                        </div>
                        <input type="password" name="deepseek_api_key" value="{{ $deepseekApiKey ?? '' }}" placeholder="sk-..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-sky-500/40 focus:border-sky-500 font-mono transition">
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-slate-300">Select DeepSeek Model</label>
                            <span class="text-[10px] text-sky-400 font-mono">Ultra-Low Cost (~$0.0001/email)</span>
                        </div>
                        <select @change="changeModel($event.target.value)"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-sky-500/40 focus:border-sky-500 font-medium transition cursor-pointer">
                            <option value="deepseek-chat" :selected="deepseekModel === 'deepseek-chat' && !isCustom">DeepSeek-V3 (deepseek-chat) — Recommended for High-Converting Cold Email</option>
                            <option value="deepseek-reasoner" :selected="deepseekModel === 'deepseek-reasoner' && !isCustom">DeepSeek-R1 (deepseek-reasoner) — Advanced Chain-of-Thought Reasoning</option>
                            <option value="CUSTOM" :selected="isCustom">✏️ Enter Custom Model Identifier...</option>
                        </select>
                        <div x-show="isCustom" x-transition class="pt-1.5">
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">Custom DeepSeek Model</label>
                            <input type="text" x-model="customDeepseek" placeholder="e.g. deepseek-chat"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-sky-500/40 font-mono">
                        </div>
                        <input type="hidden" name="deepseek_model" :value="isCustom ? customDeepseek : deepseekModel">
                    </div>
                </div>

                <!-- OpenRouter Key & Model -->
                <div x-show="activeProvider === 'openrouter'" class="space-y-3.5" x-data="{
                    currentModel: '{{ $openrouterModel ?? 'google/gemma-4-31b-it:free' }}',
                    customModel: '{{ $openrouterModel ?? '' }}',
                    isCustom: false,
                    fetching: false,
                    freeModels: @js($openrouterFreeModels ?? []),
                    init() {
                        const exists = this.freeModels.some(m => m.id === this.currentModel);
                        const knownPaid = ['meta-llama/llama-3.3-70b-instruct', 'deepseek/deepseek-chat', 'openai/gpt-4o-mini'];
                        if (!exists && !knownPaid.includes(this.currentModel) && this.currentModel !== '') {
                            this.isCustom = true;
                            this.customModel = this.currentModel;
                        }
                    },
                    selectChange(val) {
                        if (val === 'CUSTOM') {
                            this.isCustom = true;
                            if (!this.customModel) {
                                this.customModel = this.currentModel;
                            }
                        } else {
                            this.isCustom = false;
                            this.currentModel = val;
                        }
                    },
                    async fetchLiveModels() {
                        this.fetching = true;
                        try {
                            const res = await fetch('{{ route('settings.openrouter-models') }}', {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            });
                            const data = await res.json();
                            if (data.models && data.models.length > 0) {
                                this.freeModels = data.models;
                            }
                        } catch (e) {
                            console.error('Failed to fetch OpenRouter models:', e);
                        } finally {
                            this.fetching = false;
                        }
                    }
                }">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-amber-300">OpenRouter API Key</label>
                            <a href="https://openrouter.ai/keys" target="_blank" class="text-amber-400 hover:text-amber-300 underline text-[11px]">Get OpenRouter Key from openrouter.ai/keys &rarr;</a>
                        </div>
                        <input type="password" name="openrouter_api_key" value="{{ $openrouterApiKey ?? '' }}" placeholder="sk-or-v1-..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-amber-500/40 focus:border-amber-500 font-mono transition">
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-xs">
                            <label class="font-semibold text-slate-300">Select AI Model</label>
                            <button type="button" @click="fetchLiveModels()" :disabled="fetching"
                                class="inline-flex items-center space-x-1.5 text-[11px] text-amber-400 hover:text-amber-300 bg-amber-500/10 hover:bg-amber-500/20 px-2 py-1 rounded-lg border border-amber-500/20 transition">
                                <svg class="w-3 h-3" :class="{'animate-spin': fetching}" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                </svg>
                                <span x-text="fetching ? 'Fetching...' : '🔄 Live Refresh Free Models'"></span>
                            </button>
                        </div>

                        <!-- Dropdown Selector -->
                        <select @change="selectChange($event.target.value)"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:ring-2 focus:ring-amber-500/40 focus:border-amber-500 font-medium transition cursor-pointer">
                            <optgroup label="🟢 100% Free Models (No Credits Needed)">
                                <template x-for="model in freeModels" :key="model.id">
                                    <option :value="model.id" :selected="currentModel === model.id && !isCustom" x-text="model.name + ' (' + model.id + ')'"></option>
                                </template>
                            </optgroup>
                            <optgroup label="⚡ High-Performance Low-Cost Models (~$0.0001/email)">
                                <option value="meta-llama/llama-3.3-70b-instruct" :selected="currentModel === 'meta-llama/llama-3.3-70b-instruct' && !isCustom">Meta: Llama 3.3 70B Instruct (Top Pick for Cold Email)</option>
                                <option value="deepseek/deepseek-chat" :selected="currentModel === 'deepseek/deepseek-chat' && !isCustom">DeepSeek: DeepSeek-V3</option>
                                <option value="openai/gpt-4o-mini" :selected="currentModel === 'openai/gpt-4o-mini' && !isCustom">OpenAI: GPT-4o Mini</option>
                            </optgroup>
                            <optgroup label="⚙️ Custom / Manual Entry">
                                <option value="CUSTOM" :selected="isCustom">✏️ Enter Custom Model Identifier...</option>
                            </optgroup>
                        </select>

                        <!-- Custom Model Input Field (if user selects Custom) -->
                        <div x-show="isCustom" x-transition class="pt-1.5">
                            <label class="block text-[11px] font-semibold text-slate-400 mb-1">Enter Custom Model Identifier</label>
                            <input type="text" x-model="customModel" placeholder="e.g. anthropic/claude-3.5-haiku"
                                class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-amber-500/40 font-mono">
                        </div>

                        <!-- Hidden input bound to form submit -->
                        <input type="hidden" name="openrouter_model" :value="isCustom ? customModel : currentModel">

                        <div class="flex items-center justify-between text-[11px] pt-1">
                            <span class="text-slate-400">Selected Model: <strong class="text-amber-300 font-mono" x-text="isCustom ? customModel : currentModel"></strong></span>
                            <span class="text-emerald-400 text-[10px] font-semibold bg-emerald-500/10 px-2 py-0.5 rounded border border-emerald-500/20"
                                x-show="(isCustom ? customModel : currentModel).endsWith(':free')">
                                ✓ 100% Free Model
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-6 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                Save All Settings
            </button>
        </div>
    </form>

    <!-- Test Notification Trigger Card -->
    <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
        <div>
            <h3 class="text-sm font-bold text-white tracking-tight">Test Notification Dispatch</h3>
            <p class="text-xs text-slate-400 mt-0.5">Sends a live test notification ping to your configured Telegram bot or Discord channel.</p>
        </div>

        <form action="{{ route('settings.test-notification') }}" method="POST">
            @csrf
            <button type="submit" class="bg-slate-800 hover:bg-slate-750 text-slate-200 font-semibold px-4 py-2.5 rounded-xl text-xs transition border border-slate-700 flex items-center space-x-1.5">
                <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                <span>Send Test Alert Ping</span>
            </button>
        </form>
    </div>

    <!-- Test Active AI Engine Connection Card (Dynamically updates with activeProvider!) -->
    <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
        <div>
            <h3 class="text-sm font-bold text-white tracking-tight flex items-center space-x-2">
                <span class="w-2 h-2 rounded-full animate-pulse"
                    :class="activeProvider === 'groq' ? 'bg-emerald-400' : (activeProvider === 'deepseek' ? 'bg-sky-400' : (activeProvider === 'openrouter' ? 'bg-amber-400' : 'bg-violet-400'))"></span>
                <span x-text="'Test Active AI Connection (' + (activeProvider === 'groq' ? 'Groq Cloud' : (activeProvider === 'deepseek' ? 'DeepSeek AI' : (activeProvider === 'openrouter' ? 'OpenRouter' : 'Google Gemini'))) + ')'"></span>
            </h3>
            <p class="text-xs text-slate-400 mt-0.5"
                x-text="'Sends a live test ping to verify your ' + (activeProvider === 'groq' ? 'Groq (Llama 3.3)' : (activeProvider === 'deepseek' ? 'DeepSeek (V3/R1)' : (activeProvider === 'openrouter' ? 'OpenRouter' : 'Gemini 3.5 Flash'))) + ' API key and model readiness.'"></p>
        </div>

        <form action="{{ route('settings.test-ai') }}" method="POST">
            @csrf
            <input type="hidden" name="ai_provider" :value="activeProvider">
            <button type="submit"
                class="text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg flex items-center space-x-1.5"
                :class="activeProvider === 'groq' ? 'bg-emerald-600 hover:bg-emerald-500 shadow-emerald-600/25' : (activeProvider === 'deepseek' ? 'bg-sky-600 hover:bg-sky-500 shadow-sky-600/25' : (activeProvider === 'openrouter' ? 'bg-amber-600 hover:bg-amber-500 shadow-amber-600/25' : 'bg-violet-600 hover:bg-violet-500 shadow-violet-600/25'))">
                <svg class="w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                </svg>
                <span x-text="'Test ' + (activeProvider === 'groq' ? 'Groq' : (activeProvider === 'deepseek' ? 'DeepSeek' : (activeProvider === 'openrouter' ? 'OpenRouter' : 'Gemini'))) + ' API Key'"></span>
            </button>
        </form>
    </div>

    <!-- 1-Click Flush Application Cache Card with Live AJAX Feedback -->
    <div x-data="{ flushing: false, flushSuccess: '', flushError: '' }" class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm">
        <template x-if="flushSuccess">
            <div class="mb-4 p-3 bg-emerald-950/70 border border-emerald-500/40 text-emerald-200 rounded-xl text-xs font-medium flex items-center justify-between">
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span x-text="flushSuccess"></span>
                </div>
                <button type="button" @click="flushSuccess = ''" class="text-emerald-400 hover:text-white">&times;</button>
            </div>
        </template>

        <template x-if="flushError">
            <div class="mb-4 p-3 bg-rose-950/70 border border-rose-500/40 text-rose-200 rounded-xl text-xs font-medium flex items-center justify-between">
                <div class="flex items-center space-x-2">
                    <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span x-text="flushError"></span>
                </div>
                <button type="button" @click="flushError = ''" class="text-rose-400 hover:text-white">&times;</button>
            </div>
        </template>

        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-bold text-white tracking-tight flex items-center space-x-2">
                    <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                    <span>Flush Application Cache & Config</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">Flush application cache and compiled views directly from the dashboard without using SSH terminal.</p>
            </div>

            <button type="button"
                :disabled="flushing"
                @click="
                    flushing = true;
                    flushSuccess = '';
                    flushError = '';
                    fetch('{{ route('system.clear-cache') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        flushing = false;
                        if (data.success) {
                            flushSuccess = data.message;
                        } else {
                            flushError = data.error || 'Cache clear failed.';
                        }
                    })
                    .catch(err => {
                        flushing = false;
                        flushError = 'Error: ' + err.message;
                    })
                "
                class="bg-amber-600/20 hover:bg-amber-600/30 text-amber-300 hover:text-amber-200 border border-amber-500/30 font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 flex items-center space-x-2 disabled:opacity-60 cursor-pointer">
                <svg x-show="!flushing" class="w-3.5 h-3.5 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                <svg x-show="flushing" class="animate-spin w-3.5 h-3.5 text-amber-400" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span x-text="flushing ? 'Flushing Cache...' : '⚡ Flush Application Cache'"></span>
            </button>
        </div>
    </div>
</div>
@endsection
