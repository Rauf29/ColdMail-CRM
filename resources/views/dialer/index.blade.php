@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="dialerApp()">
    <!-- Top Telemetry & Controls Bar -->
    <div class="relative bg-gradient-to-b from-[#111625] to-[#0c101c] p-5 sm:p-6 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 space-y-4 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-3">
                    <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white flex items-center space-x-2.5">
                        <span class="w-8 h-8 rounded-xl bg-gradient-to-tr from-emerald-600 via-teal-500 to-cyan-500 flex items-center justify-center text-white shadow-md shadow-emerald-500/25 text-sm ring-1 ring-white/20">
                            📞
                        </span>
                        <span>USA Cold Calling & Power Dialer</span>
                    </h1>
                    @if($isTwilioReady)
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-mono font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 shadow-[0_0_12px_rgba(16,185,129,0.15)]">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span>Twilio Ready &bull; Caller ID: {{ $callerId }}</span>
                        </span>
                    @elseif(auth()->user()?->isAdmin())
                        <button type="button" @click="settingsModalOpen = true" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-mono font-semibold bg-amber-500/15 text-amber-300 border border-amber-500/30 hover:bg-amber-500/25 transition">
                            <span>⚙️ Setup Twilio Credentials</span>
                        </button>
                    @else
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-mono font-semibold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                            <span>⚠️ Number Not Assigned &bull; Contact Admin</span>
                        </span>
                    @endif
                </div>
                <p class="text-slate-400 text-xs sm:text-sm mt-1">
                    Browser-to-phone WebRTC calling. Dial dental prospects directly from your PC with 1-click dispositions & live audit intelligence.
                </p>
                @if(empty($callerId) && !auth()->user()?->isAdmin())
                    <div class="mt-3 p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-200 flex items-center gap-2">
                        <span>⚠️</span>
                        <span><strong>Your Twilio number is not assigned yet.</strong> Please contact your Admin to assign a dedicated Twilio calling number before placing calls or sending SMS.</span>
                    </div>
                @endif
            </div>

            <!-- Audience Filter & Clean Action Buttons -->
            <div class="flex items-center flex-wrap gap-2.5">
                <!-- Queue & Status Filters -->
                <form method="GET" action="{{ route('dialer.index') }}" class="inline-flex items-center gap-2 flex-wrap">
                    <select name="list_id" onchange="this.form.submit()" class="bg-black/50 text-white text-xs font-semibold rounded-xl border border-white/[0.08] px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        <option value="">All Lists ({{ $totalCallableCount }} leads)</option>
                        @foreach($lists as $list)
                            <option value="{{ $list->id }}" {{ (string)$selectedListId === (string)$list->id ? 'selected' : '' }}>
                                {{ $list->name }} ({{ $list->contacts_count }} leads)
                            </option>
                        @endforeach
                    </select>

                    <select name="queue_filter" onchange="this.form.submit()" class="bg-black/50 text-white text-xs font-semibold rounded-xl border border-white/[0.08] px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        <option value="all" {{ ($queueFilter ?? 'all') === 'all' ? 'selected' : '' }}>All Leads ({{ $totalCallableCount }})</option>
                        <option value="uncalled" {{ ($queueFilter ?? '') === 'uncalled' ? 'selected' : '' }}>⚡ Uncalled Only ({{ $uncalledCount }})</option>
                        <option value="biz_hours" {{ ($queueFilter ?? '') === 'biz_hours' ? 'selected' : '' }}>🕒 In Business Hours ({{ $bizHoursCount }})</option>
                        <option value="interested" {{ ($queueFilter ?? '') === 'interested' ? 'selected' : '' }}>⭐ Interested ({{ $interestedCount ?? 0 }})</option>
                        <option value="callback" {{ ($queueFilter ?? '') === 'callback' ? 'selected' : '' }}>📅 Callbacks ({{ $callbackCount ?? 0 }})</option>
                        <option value="skipped" {{ ($queueFilter ?? '') === 'skipped' ? 'selected' : '' }}>⏭️ Skipped / Call Later ({{ $skippedCount }})</option>
                        <option value="called" {{ ($queueFilter ?? '') === 'called' ? 'selected' : '' }}>✅ Called Leads ({{ $calledCount }})</option>
                    </select>
                </form>

                <!-- Import Leads Button -->
                <a href="{{ route('contacts.index') }}" class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-emerald-500/30 bg-emerald-500/10 text-emerald-300 hover:bg-emerald-500/20 hover:text-white transition flex items-center space-x-1.5 shadow-sm" title="Upload CSV or paste phone numbers">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    <span>Import Call Leads</span>
                </a>

                <!-- Toggle Manual Dialpad Mode -->
                <button type="button" @click="manualMode = !manualMode"
                    class="px-3.5 py-2 rounded-xl text-xs font-semibold border transition flex items-center space-x-1.5 shadow-sm"
                    :class="manualMode ? 'bg-indigo-600 text-white border-indigo-500 shadow-indigo-600/30' : 'bg-white/[0.04] text-slate-300 border-white/[0.08] hover:text-white hover:border-white/[0.2]'">
                    <span>🔢 Manual Dialpad</span>
                </button>

                <!-- Call History Logs -->
                <a href="{{ route('dialer.logs') }}" class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-white/[0.08] bg-white/[0.04] text-slate-300 hover:text-white hover:border-white/[0.2] transition flex items-center space-x-1.5 shadow-sm">
                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Call History</span>
                </a>

                @if(auth()->user()?->isAdmin())
                    <!-- Twilio Settings Button (Admin Only) -->
                    <button type="button" @click="settingsModalOpen = true"
                        class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-white/[0.08] bg-white/[0.04] text-slate-300 hover:text-white hover:border-white/[0.2] transition flex items-center space-x-1.5 shadow-sm">
                        <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span>Twilio Settings</span>
                    </button>
                @endif
            </div>
        </div>

        <!-- Batch Queue Progress Bar -->
        <div class="relative z-10 flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 rounded-xl bg-black/35 border border-white/[0.06] text-xs">
            <div class="flex items-center space-x-2">
                <span class="text-slate-400 font-medium">Batch Progress:</span>
                <span class="font-mono font-bold text-white">{{ $calledCount }} / {{ $totalCallableCount }} Called</span>
                <span class="text-[11px] font-mono text-emerald-400">({{ $totalCallableCount > 0 ? round(($calledCount / $totalCallableCount) * 100) : 0 }}%)</span>
            </div>
            <div class="flex items-center space-x-3 text-[11px] flex-wrap">
                <span class="text-slate-400">⏳ Uncalled: <strong class="text-slate-200 font-mono">{{ $uncalledCount }}</strong></span>
                <span class="text-amber-400">⏭️ Skipped (Call Later): <strong class="font-mono">{{ $skippedCount }}</strong></span>
                <span class="text-emerald-400">🕒 In Business Hours: <strong class="font-mono">{{ $bizHoursCount }}</strong></span>
            </div>
        </div>

        <!-- Calling Telemetry Metrics -->
        <div class="relative z-10 grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-white/[0.06]">
            <div class="bg-black/40 p-3 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block">Calls Today</span>
                <span class="text-lg font-bold text-white font-mono">{{ $todayMetrics['total_calls'] }}</span>
            </div>
            <div class="bg-black/40 p-3 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block">Connected Calls</span>
                <span class="text-lg font-bold text-emerald-400 font-mono">{{ $todayMetrics['connected'] }}</span>
            </div>
            <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-850">
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block">Total Talk Time</span>
                <span class="text-lg font-bold text-indigo-400 font-mono">{{ $todayMetrics['total_talk_time_minutes'] }} min</span>
            </div>
            <div class="bg-slate-950/60 p-3 rounded-xl border border-slate-850">
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block">Interested Leads</span>
                <span class="text-lg font-bold text-amber-400 font-mono">{{ $todayMetrics['interested_leads'] }} ⭐</span>
            </div>
        </div>
    </div>

    <!-- VIEW 1: MANUAL DIALPAD & DIRECT CALLING STUDIO (Always available for test or direct dial) -->
    <div x-show="manualMode || !{{ $activeContact ? 'true' : 'false' }}" x-cloak class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left: Direct Phone Input, Presets & Keypad (5 cols) -->
            <div class="lg:col-span-5 bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
                <div class="border-b border-slate-800/80 pb-3 flex items-center justify-between">
                    <div>
                        <span class="text-[10px] font-mono text-indigo-400 uppercase tracking-wider font-semibold block">Manual Dialpad</span>
                        <h2 class="text-base font-bold text-white">Direct / Test Calling</h2>
                    </div>
                    @if($activeContact)
                        <button type="button" @click="manualMode = false" class="text-xs text-indigo-400 hover:text-indigo-300 font-semibold underline">
                            &larr; Back to Queue Lead
                        </button>
                    @endif
                </div>

                <!-- Number Input with Backspace -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-semibold text-slate-300">Target Phone Number (E.164)</label>
                    <div class="relative">
                        <input type="text" x-model="manualNumber" placeholder="+1 (555) 234-5678"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-base text-emerald-400 font-mono font-bold tracking-wider focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                        <button type="button" @click="deleteDigit()" class="absolute right-2.5 top-2.5 text-slate-400 hover:text-white text-xs px-2 py-1 rounded bg-slate-900 border border-slate-800">
                            ⌫ Backspace
                        </button>
                    </div>
                </div>

                <!-- 1-Click Test Presets -->
                <div class="space-y-1.5">
                    <span class="text-[11px] text-slate-400 font-medium">Quick 1-Click Presets:</span>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="manualNumber = '+15124418922'"
                            class="px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/25 hover:bg-emerald-500/20 transition">
                            🇺🇸 Demo Dental Lead (+15124418922)
                        </button>
                        <button type="button" @click="manualNumber = '+12145550199'"
                            class="px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/25 hover:bg-indigo-500/20 transition">
                            📞 Demo US Clinic (+12145550199)
                        </button>
                        <button type="button" @click="manualNumber = ''"
                            class="px-2.5 py-1 rounded-lg text-xs text-slate-400 hover:text-white border border-slate-800 bg-slate-950">
                            Clear
                        </button>
                    </div>
                </div>

                <!-- Keypad (3 Columns) -->
                <div class="p-3 bg-slate-950 rounded-xl border border-slate-850">
                    <div class="grid grid-cols-3 gap-2.5 max-w-[280px] mx-auto">
                        <template x-for="item in [
                            { d: '1', sub: '' },
                            { d: '2', sub: 'ABC' },
                            { d: '3', sub: 'DEF' },
                            { d: '4', sub: 'GHI' },
                            { d: '5', sub: 'JKL' },
                            { d: '6', sub: 'MNO' },
                            { d: '7', sub: 'PQRS' },
                            { d: '8', sub: 'TUV' },
                            { d: '9', sub: 'WXYZ' },
                            { d: '*', sub: '' },
                            { d: '0', sub: '+' },
                            { d: '#', sub: '' }
                        ]" :key="item.d">
                            <button type="button" @click="appendDigit(item.d)"
                                class="h-12 rounded-xl bg-slate-900 hover:bg-indigo-600/30 border border-slate-800 hover:border-indigo-500/50 text-white font-mono flex flex-col items-center justify-center transition active:scale-95 shadow-sm">
                                <span class="text-base font-bold leading-none" x-text="item.d"></span>
                                <span class="text-[9px] text-slate-500 uppercase mt-0.5" x-text="item.sub" x-show="item.sub"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Center: Live WebRTC Softphone & Direct SMS Controller (4 cols) -->
            <div class="lg:col-span-4 bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm text-center">
                <!-- Action Switcher Pill: Call or SMS -->
                <div class="flex items-center justify-center p-1 bg-slate-950 rounded-xl border border-slate-800 max-w-[270px] mx-auto shadow-inner">
                    <button type="button" @click="manualTab = 'call'"
                        class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold transition flex items-center justify-center space-x-1.5"
                        :class="manualTab === 'call' ? 'bg-indigo-600 text-white shadow-md' : 'text-slate-400 hover:text-white'">
                        <span>📞 Voice Call</span>
                    </button>
                    <button type="button" @click="manualTab = 'sms'"
                        class="flex-1 py-1.5 px-3 rounded-lg text-xs font-semibold transition flex items-center justify-center space-x-1.5"
                        :class="manualTab === 'sms' ? 'bg-indigo-600 text-white shadow-md' : 'text-slate-400 hover:text-white'">
                        <span>💬 Direct SMS</span>
                    </button>
                </div>

                <!-- 1. Voice Softphone Tab -->
                <div x-show="manualTab === 'call'" class="space-y-4">
                    <div>
                        <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block mb-1">Live Audio Softphone</span>
                        <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full text-xs font-mono font-semibold"
                            :class="{
                                'bg-slate-800 text-slate-300 border border-slate-700': callState === 'idle',
                                'bg-amber-500/15 text-amber-300 border border-amber-500/30 animate-pulse': callState === 'connecting' || callState === 'ringing',
                                'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30': callState === 'connected',
                                'bg-rose-500/15 text-rose-300 border border-rose-500/30': callState === 'ended'
                            }">
                            <span class="w-2 h-2 rounded-full"
                                :class="{
                                    'bg-slate-500': callState === 'idle',
                                    'bg-amber-400 animate-pulse': callState === 'connecting' || callState === 'ringing',
                                    'bg-emerald-400 animate-ping': callState === 'connected',
                                    'bg-rose-400': callState === 'ended'
                                }"></span>
                            <span x-text="statusText"></span>
                        </div>
                    </div>

                    <!-- Big Call Timer -->
                    <div class="py-1">
                        <div class="font-mono text-4xl sm:text-5xl font-extrabold tracking-tight"
                            :class="callState === 'connected' ? 'text-emerald-400' : 'text-slate-500'"
                            x-text="formattedDuration">00:00</div>
                        <span class="text-[11px] text-slate-500 mt-1 block">Live Connected Duration</span>
                    </div>

                    <!-- Call Action Button (Big Circular Dial / Hang Up Button) -->
                    <div class="flex justify-center items-center gap-4">
                        <template x-if="callState === 'idle' || callState === 'ended'">
                            <button type="button" @click="startTargetCall(manualNumber)"
                                :disabled="!isTwilioReady || !manualNumber"
                                class="w-20 h-20 rounded-full bg-emerald-600 hover:bg-emerald-500 text-white flex flex-col items-center justify-center shadow-xl shadow-emerald-900/40 transition-transform active:scale-95 disabled:opacity-40 disabled:cursor-not-allowed group">
                                <svg class="w-8 h-8 text-white group-hover:scale-110 transition" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.24 1.02l-2.21 2.2z"/>
                                </svg>
                                <span class="text-[10px] font-bold mt-1 uppercase">Call</span>
                            </button>
                        </template>

                        <template x-if="callState === 'connecting' || callState === 'ringing' || callState === 'connected'">
                            <button type="button" @click="hangupCall()"
                                class="w-20 h-20 rounded-full bg-rose-600 hover:bg-rose-500 text-white flex flex-col items-center justify-center shadow-xl shadow-rose-900/40 transition-transform active:scale-95 animate-pulse">
                                <svg class="w-8 h-8 text-white rotate-[135deg]" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.24 1.02l-2.21 2.2z"/>
                                </svg>
                                <span class="text-[10px] font-bold mt-1 uppercase">Hang Up</span>
                            </button>
                        </template>
                    </div>

                    <!-- Mute & IVR Keypad Controls -->
                    <div class="flex items-center justify-center space-x-3 pt-1">
                        <button type="button" @click="toggleMute()" :disabled="callState !== 'connected'"
                            class="px-3.5 py-1.5 rounded-xl border text-xs font-semibold transition flex items-center space-x-1.5 disabled:opacity-40"
                            :class="isMuted ? 'bg-amber-500/20 text-amber-300 border-amber-500/40' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'">
                            <span x-text="isMuted ? '🔇 Unmute' : '🎤 Mute Mic'"></span>
                        </button>
                        <button type="button" @click="keypadOpen = !keypadOpen" :disabled="callState !== 'connected'"
                            class="px-3.5 py-1.5 rounded-xl border text-xs font-semibold transition flex items-center space-x-1.5 disabled:opacity-40"
                            :class="keypadOpen ? 'bg-indigo-600/25 text-indigo-300 border-indigo-500/40' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'">
                            <span>🔢 Keypad</span>
                        </button>
                    </div>

                    <!-- Live In-Call IVR / DTMF Keypad -->
                    <div x-show="keypadOpen && callState === 'connected'" x-cloak class="mt-3 p-3 rounded-xl bg-slate-950/90 border border-indigo-500/30 space-y-2.5">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="text-slate-400 font-semibold">IVR / DTMF Keypad</span>
                            <span class="font-mono text-emerald-400" x-text="dtmfHistory ? ('Sent: ' + dtmfHistory) : 'Tap digit'"></span>
                        </div>
                        <div class="grid grid-cols-3 gap-1.5">
                            <template x-for="d in ['1','2','3','4','5','6','7','8','9','*','0','#']" :key="'m-'+d">
                                <button type="button" @click="sendDtmf(d)"
                                    class="py-2 rounded-lg bg-slate-900 hover:bg-indigo-600/30 active:scale-95 border border-slate-800 hover:border-indigo-500/40 text-white font-mono font-bold text-sm transition"
                                    x-text="d"></button>
                            </template>
                        </div>
                    </div>

                    <!-- Notice -->
                    <div class="text-[11px] text-slate-500 pt-2 border-t border-slate-850">
                        Outgoing Caller ID: <strong class="text-slate-300 font-mono">{{ $callerId ?: '+17372508034' }}</strong>
                        <br><span class="text-slate-500">Audio: Auto-detected (Headphones / PC Mic)</span>
                    </div>
                </div>

                <!-- 2. Direct SMS Studio Tab -->
                <div x-show="manualTab === 'sms'" x-cloak class="space-y-3.5 text-left">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-800">
                        <div>
                            <span class="text-[10px] uppercase tracking-wider text-indigo-400 font-bold block">Twilio Programmable SMS</span>
                            <h3 class="text-sm font-bold text-white">Manual SMS Dispatch</h3>
                        </div>
                        <span class="text-[11px] font-mono text-emerald-400 px-2 py-0.5 rounded bg-emerald-500/10 border border-emerald-500/20" x-text="manualNumber || 'No Phone Set'"></span>
                    </div>

                    <!-- Quick 1-Click Templates -->
                    <div class="space-y-1">
                        <span class="text-[11px] text-slate-400 font-medium block">Quick 1-Click Templates:</span>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" @click="setManualSmsTemplate('missed_call')"
                                class="text-[10px] px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-indigo-300 border border-slate-700 transition">
                                📞 Missed Call
                            </button>
                            <button type="button" @click="setManualSmsTemplate('free_audit')"
                                class="text-[10px] px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-emerald-300 border border-slate-700 transition">
                                🚀 Free Audit
                            </button>
                            <button type="button" @click="setManualSmsTemplate('intro')"
                                class="text-[10px] px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-amber-300 border border-slate-700 transition">
                                👋 Outreach Intro
                            </button>
                            <button type="button" @click="setManualSmsTemplate('test')"
                                class="text-[10px] px-2 py-0.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-purple-300 border border-slate-700 transition">
                                🧪 Test Ping
                            </button>
                        </div>
                    </div>

                    <!-- Message Textarea -->
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs">
                            <label class="text-slate-300 font-semibold">SMS Message Body</label>
                            <span class="text-[11px] font-mono text-slate-500" x-text="manualSmsText.length + ' / 160 chars'"></span>
                        </div>
                        <textarea x-model="manualSmsText" rows="4" placeholder="Type direct SMS text here or select a quick template above..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white placeholder-slate-500 font-mono focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                    </div>

                    <!-- Send Button -->
                    <button type="button" @click="sendDirectManualSms()"
                        :disabled="sendingManualSms || !manualNumber || !manualSmsText.trim()"
                        class="w-full bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white font-bold py-2.5 px-4 rounded-xl text-xs shadow-lg shadow-indigo-950/50 transition active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center space-x-2">
                        <span x-show="!sendingManualSms">💬 Send Direct SMS via Twilio ➔</span>
                        <span x-show="sendingManualSms">Sending SMS via Twilio...</span>
                    </button>

                    <!-- Notice -->
                    <div class="text-[11px] text-slate-500 pt-2 border-t border-slate-850 flex items-center justify-between">
                        <span>From: <strong class="text-slate-300 font-mono">{{ $callerId ?: '+17372508034' }}</strong></span>
                        <span class="text-[10px] text-slate-400">Twilio 100 Free SMS Quota</span>
                    </div>
                </div>
            </div>

            <!-- Right: Outcome & Log Saver (3 cols) -->
            <div class="lg:col-span-3 bg-slate-900/60 p-5 rounded-2xl border transition duration-300 space-y-4 shadow-sm"
                :class="callState === 'ended' && !selectedDisposition ? 'border-indigo-500/80 ring-2 ring-indigo-500/20' : 'border-slate-800/80'">
                <div class="border-b border-slate-800/80 pb-3 flex items-center justify-between">
                    <div>
                        <span class="text-[10px] font-mono text-indigo-400 uppercase tracking-wider font-semibold block">Disposition</span>
                        <h2 class="text-base font-bold text-white">Call Outcome & Notes</h2>
                    </div>
                    <span x-show="callState === 'ended' && !selectedDisposition" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 animate-pulse">
                        ⚡ Select Outcome
                    </span>
                    <span x-show="selectedDisposition" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                        ✓ Selected
                    </span>
                </div>

                <!-- 1-Click Dispositions -->
                <div class="grid grid-cols-2 gap-2">
                    <template x-for="disp in [
                        { id: 'interested', label: '⭐ Interested', color: 'bg-emerald-950/60 text-emerald-300 border-emerald-500/40 hover:bg-emerald-900/60' },
                        { id: 'callback', label: '📅 Callback', color: 'bg-sky-950/60 text-sky-300 border-sky-500/40 hover:bg-sky-900/60' },
                        { id: 'left_voicemail', label: '📼 Voicemail', color: 'bg-indigo-950/60 text-indigo-300 border-indigo-500/40 hover:bg-indigo-900/60' },
                        { id: 'gatekeeper', label: '🛡️ Gatekeeper', color: 'bg-amber-950/60 text-amber-300 border-amber-500/40 hover:bg-amber-900/60' },
                        { id: 'no_answer', label: '📵 No Answer', color: 'bg-slate-800 text-slate-300 border-slate-700 hover:bg-slate-700' },
                        { id: 'not_interested', label: '✖️ Not Interested', color: 'bg-rose-950/60 text-rose-300 border-rose-500/40 hover:bg-rose-900/60' }
                    ]" :key="disp.id">
                        <button type="button" @click="selectedDisposition = disp.id"
                            class="p-2.5 rounded-xl text-[11px] font-bold border transition text-center flex items-center justify-center space-x-1"
                            :class="[
                                disp.color,
                                selectedDisposition === disp.id ? 'ring-2 ring-indigo-400 scale-[1.02] shadow-lg shadow-indigo-950/50' : 'opacity-85 hover:opacity-100'
                            ]">
                            <span x-text="disp.label"></span>
                        </button>
                    </template>
                </div>

                <!-- Notes -->
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-300">Call Notes</label>
                    <textarea x-model="callNotes" rows="3" placeholder="Spoke with receptionist, verified audio clarity..."
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl p-2.5 text-xs text-white placeholder-slate-500 focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                </div>

                <button type="button" @click="saveManualCallLog()"
                    :disabled="savingOutcome || !selectedDisposition || !manualNumber"
                    class="w-full bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500 text-white font-bold py-2.5 px-4 rounded-xl text-xs shadow-lg shadow-indigo-950/50 transition active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed">
                    <span x-text="savingOutcome ? 'Saving...' : '💾 Save Call Log to History'"></span>
                </button>

                @if(!$activeContact)
                    <div class="p-3 bg-slate-950 rounded-xl border border-slate-800/80 text-[11px] text-slate-400 space-y-2 mt-2">
                        <strong class="text-white block">💡 Queue Mode Info:</strong>
                        <span>Currently 0 leads with phone numbers in your queue. Import a CSV with a Phone column to unlock automated 1-click lead queues with AI website audits.</span>
                        <a href="{{ route('contacts.index') }}" class="inline-block text-indigo-400 hover:text-indigo-300 font-semibold underline">
                            Go to Contacts & Import Leads &rarr;
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- VIEW 2: AUTOMATED LEAD QUEUE & PROSPECT DOSSIER (Shown when active lead exists & not in manual mode) -->
    @if($activeContact)
        <div x-show="!manualMode" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Column 1: Prospect Dossier & Live Intel (4 cols) -->
            <div class="lg:col-span-4 bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
                <!-- Contact Header with Queue Navigation -->
                <div class="flex items-start justify-between border-b border-slate-800/80 pb-3 gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center space-x-2">
                            <span class="text-[10px] font-mono text-indigo-400 uppercase tracking-wider font-semibold">Active Lead Dossier</span>
                            @if(isset($totalInFilteredQueue) && $totalInFilteredQueue > 0)
                                <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-slate-800 text-slate-300 border border-slate-700">
                                    Queue: #{{ $currentQueuePosition }} of {{ $totalInFilteredQueue }}
                                </span>
                            @endif
                        </div>
                        <h2 class="text-base sm:text-lg font-bold text-white truncate mt-0.5" title="{{ $activeContact->company ?: $activeContact->first_name }}">
                            {{ $activeContact->company ?: ($activeContact->first_name . ' ' . $activeContact->last_name) }}
                        </h2>
                        @if($activeContact->company && $activeContact->first_name)
                            <span class="text-xs text-slate-400 block truncate">Attn: {{ $activeContact->first_name }} {{ $activeContact->last_name }}</span>
                        @endif
                        @if($emailBadge = $activeContact->email_outreach_badge)
                            <div class="mt-1.5">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $emailBadge['class'] }}" title="{{ $emailBadge['title'] }}">
                                    {{ $emailBadge['label'] }}
                                </span>
                            </div>
                        @endif
                    </div>

                    <!-- Queue Sequential Navigation Arrows -->
                    <div class="flex items-center space-x-1 shrink-0">
                        @if(isset($prevContact) && $prevContact)
                            <a href="{{ route('dialer.index', ['contact_id' => $prevContact->id, 'list_id' => $selectedListId, 'queue_filter' => $queueFilter]) }}"
                               class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-750 text-slate-300 hover:text-white border border-slate-700 transition text-xs font-mono"
                               title="Previous Lead in Queue">
                                ⬅️
                            </a>
                        @endif
                        @if(isset($nextContact) && $nextContact)
                            <a href="{{ route('dialer.index', ['contact_id' => $nextContact->id, 'list_id' => $selectedListId, 'queue_filter' => $queueFilter]) }}"
                               class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-750 text-slate-300 hover:text-white border border-slate-700 transition text-xs font-mono"
                               title="Next Lead in Queue">
                                ➔
                            </a>
                        @endif
                        @if($activeContact->call_disposition)
                            <span class="ml-1 px-2 py-0.5 rounded text-[10px] font-mono font-semibold {{ $activeContact->callLogs->first()?->disposition_badge['class'] ?? 'bg-slate-800 text-slate-300' }}">
                                {{ ucfirst(str_replace('_', ' ', $activeContact->call_disposition)) }}
                            </span>
                        @endif
                    </div>
                </div>

                <!-- Phone & Direct Calling Details -->
                <div class="bg-slate-950 p-3.5 rounded-xl border border-slate-850 space-y-2">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400 font-medium">Direct Phone:</span>
                        <span class="text-emerald-400 font-mono font-bold text-sm tracking-wide">
                            {{ $activeContact->display_phone ?: 'No phone found' }}
                        </span>
                    </div>

                    @php
                        $loc = $activeContact->getCustomVariable(['city', 'actual_city', 'actual city', 'target_location', 'location', 'address'], 'United States');
                        $fullAddress = $activeContact->getCustomVariable(['address', 'full_address']);
                        $tz = $activeContact->resolveTimezone();
                        $localTime = $tz ? now()->setTimezone($tz) : null;
                        $isBizHours = $tz ? $activeContact->isWithinLocalBusinessHours(8, 17) : false;

                        $mapsRank = $activeContact->getCustomVariable(['google maps rank', 'google_maps_rank', 'rank']);
                        $mapsPage = $activeContact->getCustomVariable(['google maps page', 'google_maps_page', 'page']);
                        $rating = $activeContact->getCustomVariable(['rating', 'stars']);
                        $reviewsCount = $activeContact->getCustomVariable(['reviews count', 'reviews_count', 'reviews']);
                        $mapsUrl = $activeContact->getCustomVariable(['google maps url', 'google_maps_url', 'maps_url']);

                        $webAudit = $activeContact->getCustomVariable(['web & design audit', 'web_&_design_audit', 'web_design_audit', 'design_audit']);
                        $seoAudit = $activeContact->getCustomVariable(['seo & local seo audit', 'seo_&_local_seo_audit', 'seo_audit', 'local_seo_audit']);
                    @endphp

                    <div class="flex items-center justify-between text-xs pt-2 border-t border-slate-900">
                        <span class="text-slate-400">Location:</span>
                        <span class="text-slate-200 font-medium truncate max-w-[180px]">{{ $loc }}</span>
                    </div>

                    @if($fullAddress && $fullAddress !== $loc)
                        <div class="text-[11px] text-slate-400 leading-snug truncate" title="{{ $fullAddress }}">
                            📍 {{ $fullAddress }}
                        </div>
                    @endif

                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400">Prospect Local Time:</span>
                        @if($localTime)
                            <span class="inline-flex items-center gap-1 font-mono text-xs {{ $isBizHours ? 'text-emerald-400' : 'text-amber-400' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isBizHours ? 'bg-emerald-400' : 'bg-amber-400 animate-pulse' }}"></span>
                                <span>{{ $localTime->format('g:i A') }} ({{ $tz }})</span>
                            </span>
                        @else
                            <span class="text-xs font-mono text-amber-400">Unknown Timezone</span>
                        @endif
                    </div>

                    @if(!$localTime)
                        <div class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-between text-xs mt-1.5">
                            <div class="flex items-center space-x-1.5 text-amber-300">
                                <span class="text-sm">⚠️</span>
                                <span class="text-[11px] leading-tight font-medium">Unknown Local Timezone — Verify hours before calling</span>
                            </div>
                        </div>
                    @elseif(!$isBizHours)
                        <div class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-between text-xs mt-1.5">
                            <div class="flex items-center space-x-1.5 text-amber-300">
                                <span class="text-sm">🌙</span>
                                <span class="text-[11px] leading-tight font-medium">Outside Business Hours ({{ $localTime->format('g:i A') }})</span>
                            </div>
                            <button type="button" @click="skipLead({{ $activeContact->id }})"
                                class="px-2 py-1 rounded bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 text-[10px] font-semibold border border-amber-500/40 whitespace-nowrap transition">
                                ⏭️ Skip Lead
                            </button>
                        </div>
                    @else
                        <div class="p-2 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center space-x-1.5 text-xs text-emerald-300 mt-1.5">
                            <span>🟢</span>
                            <span class="text-[11px] font-medium">Open Business Hours ({{ $localTime->format('g:i A') }}) — Safe to Cold Call!</span>
                        </div>
                    @endif
                </div>

                <!-- Google Maps Rank & Reputation (from Lead Sheet) -->
                @if($mapsRank || $rating || $mapsUrl)
                    <div class="bg-slate-950 p-3.5 rounded-xl border border-slate-850 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Google Maps Presence</span>
                            @if($mapsUrl)
                                <a href="{{ $mapsUrl }}" target="_blank" class="text-[10px] text-indigo-400 hover:text-indigo-300 font-semibold underline flex items-center space-x-1">
                                    <span>View on Maps</span>
                                    <span>&rarr;</span>
                                </a>
                            @endif
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            @if($mapsRank)
                                <div class="bg-slate-900/80 p-2 rounded-lg border border-slate-850">
                                    <span class="text-[10px] text-slate-500 block">Maps Rank</span>
                                    <span class="font-bold text-amber-400 font-mono">{{ $mapsRank }}</span>
                                    @if($mapsPage)
                                        <span class="text-[10px] text-slate-400 block font-mono">({{ $mapsPage }})</span>
                                    @endif
                                </div>
                            @endif
                            @if($rating)
                                <div class="bg-slate-900/80 p-2 rounded-lg border border-slate-850">
                                    <span class="text-[10px] text-slate-500 block">Rating & Reviews</span>
                                    <span class="font-bold text-amber-300 font-mono">{{ $rating }} ⭐</span>
                                    @if($reviewsCount)
                                        <span class="text-[10px] text-slate-400 block font-mono">({{ $reviewsCount }} reviews)</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                <!-- Website & SEO Audit Snapshot (Live or Sheet Pre-computed) -->
                @php
                    $rawDialerWeb = trim((string) ($activeContact->website ?? ''));
                    $isRealWebsite = $rawDialerWeb !== ''
                        && !str_contains(strtolower($rawDialerWeb), 'google.com/maps')
                        && !str_contains(strtolower($rawDialerWeb), 'maps.google.com')
                        && !str_contains(strtolower($rawDialerWeb), 'goo.gl/maps');
                    $hasRealAudit = $audit && !str_contains(strtolower((string) $audit->url), 'google.com/maps') && !str_contains(strtolower((string) $audit->url), 'maps.google.com');
                @endphp
                <div class="bg-slate-950 p-3.5 rounded-xl border border-slate-850 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider">Website & Audit Intel</span>
                        @if($isRealWebsite)
                            <a href="{{ $activeContact->website }}" target="_blank" class="text-xs text-indigo-400 hover:text-indigo-300 underline truncate max-w-[150px]">
                                {{ parse_url($activeContact->website, PHP_URL_HOST) ?: $activeContact->website }}
                            </a>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-300 border border-rose-500/30">🔥 No Website</span>
                        @endif
                    </div>

                    <!-- Lead Sheet Pre-computed Audits -->
                    @if($webAudit || $seoAudit)
                        <div class="space-y-2 text-xs pt-1 border-t border-slate-900">
                            @if($webAudit)
                                <div>
                                    <span class="text-[10px] uppercase tracking-wider font-bold text-sky-400 block mb-0.5">Design / Web Experience:</span>
                                    <p class="text-[11px] text-slate-300 leading-snug bg-slate-900/60 p-2 rounded-lg border border-slate-850">
                                        {{ $webAudit }}
                                    </p>
                                </div>
                            @endif

                            @if($seoAudit)
                                <div>
                                    <span class="text-[10px] uppercase tracking-wider font-bold text-amber-400 block mb-0.5">SEO & Local Map Flaws (Pitch Points):</span>
                                    <p class="text-[11px] text-slate-300 leading-snug bg-slate-900/60 p-2 rounded-lg border border-slate-850">
                                        {{ $seoAudit }}
                                    </p>
                                </div>
                            @endif
                        </div>
                    @elseif(!$isRealWebsite)
                        <div class="text-xs text-rose-300/90 py-1 bg-rose-500/10 border border-rose-500/20 rounded-lg px-2.5">
                            🔥 No business website found — ideal pitch for a new website &amp; local SEO!
                        </div>
                    @elseif($hasRealAudit)
                        <div class="space-y-2 text-xs">
                            <div class="flex items-center justify-between text-slate-400">
                                <span>Load Time &amp; CMS:</span>
                                <span class="font-mono font-bold {{ ($audit->load_speed_grade === 'fast') ? 'text-emerald-400' : 'text-amber-400' }}">
                                    {{ $audit->load_time_seconds }}s ({{ ucfirst($audit->load_speed_grade ?? 'tested') }}) &bull; {{ $audit->cms ?? 'Custom' }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5 text-[10px]">
                                <span class="px-1.5 py-0.5 rounded border {{ $audit->has_ssl ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300' : 'bg-rose-500/10 border-rose-500/30 text-rose-300' }}">
                                    {{ $audit->has_ssl ? '🔒 SSL OK' : '⚠️ No SSL' }}
                                </span>
                                @if($audit->missing_h1)
                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/10 border border-amber-500/30 text-amber-300">Missing H1</span>
                                @endif
                                @if($audit->missing_meta_desc)
                                    <span class="px-1.5 py-0.5 rounded bg-amber-500/10 border border-amber-500/30 text-amber-300">Missing Meta Desc</span>
                                @endif
                            </div>
                            @if($audit->audit_summary)
                                <p class="text-[11px] text-slate-300 leading-snug bg-slate-900/60 p-2 rounded-lg border border-slate-850">
                                    {{ $audit->audit_summary }}
                                </p>
                            @endif
                        </div>
                    @else
                        <div x-data="{ auditing: false, auditData: null, auditError: '' }" class="text-xs text-slate-500 py-1 space-y-2">
                            <template x-if="auditData">
                                <div class="space-y-1.5 text-xs">
                                    <div class="flex items-center justify-between text-slate-400">
                                        <span>Load Time &amp; CMS:</span>
                                        <span class="font-mono font-bold text-emerald-400" x-text="auditData.load_time_seconds + 's (' + (auditData.load_speed_grade || 'tested') + ') • ' + (auditData.cms || 'Custom')"></span>
                                    </div>
                                    <p class="text-[11px] text-slate-300 leading-snug bg-slate-900/60 p-2 rounded-lg border border-slate-850" x-text="auditData.audit_summary"></p>
                                </div>
                            </template>

                            <template x-if="auditError">
                                <div class="text-[11px] text-rose-400" x-text="auditError"></div>
                            </template>

                            <div x-show="!auditData" class="flex items-center justify-between">
                                <span>No audit data attached.</span>
                                <button type="button"
                                    :disabled="auditing"
                                    @click="
                                        auditing = true;
                                        auditError = '';
                                        fetch('{{ route('contacts.audit-website', $activeContact) }}', {
                                            method: 'POST',
                                            headers: {
                                                'Accept': 'application/json',
                                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                            }
                                        })
                                        .then(r => r.json())
                                        .then(data => {
                                            auditing = false;
                                            if (data.success && data.audit) {
                                                auditData = data.audit;
                                            } else {
                                                auditError = data.error || 'Audit failed.';
                                            }
                                        })
                                        .catch(err => {
                                            auditing = false;
                                            auditError = 'Audit error: ' + err.message;
                                        });
                                    "
                                    class="text-[11px] text-indigo-400 hover:text-indigo-300 font-semibold underline cursor-pointer disabled:opacity-50">
                                    <span x-text="auditing ? 'Auditing...' : 'Run Live Audit →'"></span>
                                </button>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Previous Call Notes & History for Active Lead -->
                @if(isset($pastCalls) && $pastCalls->isNotEmpty())
                    <div class="bg-slate-950/70 p-4 rounded-xl border border-indigo-500/25 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] uppercase tracking-wider font-bold text-indigo-300">📝 Previous Call Notes</span>
                            <a href="{{ route('dialer.logs', ['search' => $activeContact->company ?: $activeContact->display_phone]) }}" class="text-[10px] text-indigo-400 hover:underline">View All &rarr;</a>
                        </div>
                        <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                            @foreach($pastCalls as $pc)
                                <div class="p-2.5 rounded-lg bg-slate-900/80 border border-slate-800 text-xs space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $pc->disposition_badge['class'] }}">
                                            {{ $pc->disposition_badge['label'] }}
                                        </span>
                                        <span class="text-[10px] font-mono text-slate-400">
                                            @if($pc->performedBy)
                                                <span class="text-indigo-300 font-sans font-semibold mr-1">Called by: {{ $pc->performedBy->name }}</span> •
                                            @endif
                                            {{ $pc->created_at->format('M d, g:i A') }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-200 whitespace-pre-line break-words leading-snug">
                                        {{ $pc->notes ?: 'No notes recorded.' }}
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <!-- Competitor Intel -->
                @if($competitor)
                    <div class="bg-slate-950 p-3.5 rounded-xl border border-slate-850 space-y-1.5">
                        <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider block">Top Local Competitor</span>
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-white font-semibold truncate">{{ $competitor->competitor_name }}</span>
                            <span class="text-amber-400 text-[11px] font-mono">Rating: {{ $competitor->rating ?? 'N/A' }} ⭐</span>
                        </div>
                    </div>
                @endif
            </div>

            <!-- Column 2: WebRTC Softphone for Queue (4 cols) -->
            <div class="lg:col-span-4 bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-5 shadow-sm text-center">
                <!-- Status Banner -->
                <div>
                    <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold block mb-1">WebRTC Softphone</span>
                    <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-full text-xs font-mono font-semibold"
                        :class="{
                            'bg-slate-800 text-slate-300 border border-slate-700': callState === 'idle',
                            'bg-amber-500/15 text-amber-300 border border-amber-500/30 animate-pulse': callState === 'connecting' || callState === 'ringing',
                            'bg-emerald-500/15 text-emerald-400 border border-emerald-500/30': callState === 'connected',
                            'bg-rose-500/15 text-rose-300 border border-rose-500/30': callState === 'ended'
                        }">
                        <span class="w-2 h-2 rounded-full"
                            :class="{
                                'bg-slate-500': callState === 'idle',
                                'bg-amber-400 animate-pulse': callState === 'connecting' || callState === 'ringing',
                                'bg-emerald-400 animate-ping': callState === 'connected',
                                'bg-rose-400': callState === 'ended'
                            }"></span>
                        <span x-text="statusText"></span>
                    </div>
                </div>

                <!-- Big Call Timer -->
                <div class="py-2">
                    <div class="font-mono text-4xl sm:text-5xl font-extrabold tracking-tight"
                        :class="callState === 'connected' ? 'text-emerald-400' : 'text-slate-500'"
                        x-text="formattedDuration">00:00</div>
                    <span class="text-[11px] text-slate-500 mt-1 block">Live Connected Duration</span>
                </div>

                <!-- Call Action Button -->
                <div class="flex justify-center items-center gap-4">
                    <template x-if="callState === 'idle' || callState === 'ended'">
                        <button type="button" @click="startTargetCall('{{ $activeContact->e164_phone }}')"
                            :disabled="!isTwilioReady || !'{{ $activeContact->e164_phone }}'"
                            class="w-20 h-20 rounded-full bg-emerald-600 hover:bg-emerald-500 text-white flex flex-col items-center justify-center shadow-xl shadow-emerald-900/40 transition-transform active:scale-95 disabled:opacity-40 disabled:cursor-not-allowed group">
                            <svg class="w-8 h-8 text-white group-hover:scale-110 transition" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.24 1.02l-2.21 2.2z"/>
                            </svg>
                            <span class="text-[10px] font-bold mt-1 uppercase">Call</span>
                        </button>
                    </template>

                    <template x-if="callState === 'connecting' || callState === 'ringing' || callState === 'connected'">
                        <button type="button" @click="hangupCall()"
                            class="w-20 h-20 rounded-full bg-rose-600 hover:bg-rose-500 text-white flex flex-col items-center justify-center shadow-xl shadow-rose-900/40 transition-transform active:scale-95 animate-pulse">
                            <svg class="w-8 h-8 text-white rotate-[135deg]" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.24 1.02l-2.21 2.2z"/>
                            </svg>
                            <span class="text-[10px] font-bold mt-1 uppercase">Hang Up</span>
                        </button>
                    </template>
                </div>

                <!-- Secondary Softphone Controls: Mute & Keypad -->
                <div class="flex items-center justify-center space-x-3 pt-2">
                    <button type="button" @click="toggleMute()" :disabled="callState !== 'connected'"
                        class="px-3.5 py-1.5 rounded-xl border text-xs font-semibold transition flex items-center space-x-1.5 disabled:opacity-40"
                        :class="isMuted ? 'bg-amber-500/20 text-amber-300 border-amber-500/40' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'">
                        <span x-text="isMuted ? '🔇 Unmute' : '🎤 Mute Mic'"></span>
                    </button>
                    <button type="button" @click="keypadOpen = !keypadOpen" :disabled="callState !== 'connected'"
                        class="px-3.5 py-1.5 rounded-xl border text-xs font-semibold transition flex items-center space-x-1.5 disabled:opacity-40"
                        :class="keypadOpen ? 'bg-indigo-600/25 text-indigo-300 border-indigo-500/40' : 'bg-slate-950 text-slate-300 border-slate-800 hover:text-white'">
                        <span>🔢 Keypad</span>
                    </button>
                </div>

                <!-- Live In-Call IVR / DTMF Keypad -->
                <div x-show="keypadOpen && callState === 'connected'" x-cloak class="p-3 rounded-xl bg-slate-950/90 border border-indigo-500/30 space-y-2.5">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-slate-400 font-semibold">IVR / DTMF Keypad</span>
                        <span class="font-mono text-emerald-400" x-text="dtmfHistory ? ('Sent: ' + dtmfHistory) : 'Tap digit'"></span>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5">
                        <template x-for="d in ['1','2','3','4','5','6','7','8','9','*','0','#']" :key="'q-'+d">
                            <button type="button" @click="sendDtmf(d)"
                                class="py-2 rounded-lg bg-slate-900 hover:bg-indigo-600/30 active:scale-95 border border-slate-800 hover:border-indigo-500/40 text-white font-mono font-bold text-sm transition"
                                x-text="d"></button>
                        </template>
                    </div>
                </div>

                <!-- Notice -->
                <div class="text-[11px] text-slate-500 pt-2 border-t border-slate-850">
                    Caller ID: <strong class="text-slate-300 font-mono">{{ $callerId ?: '+17372508034' }}</strong>
                    <br>Connected via Twilio WebRTC Voice SDK
                </div>
            </div>

            <!-- Column 3: Call Dispositions & Next Lead (4 cols) -->
            <div class="lg:col-span-4 bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
                <div class="border-b border-slate-800/80 pb-3">
                    <span class="text-[10px] font-mono text-indigo-400 uppercase tracking-wider font-semibold block">Step 2 &bull; Outcome</span>
                    <h2 class="text-base font-bold text-white">Call Dispositions & Notes</h2>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <template x-for="disp in [
                        { id: 'interested', label: '⭐ Interested', color: 'bg-emerald-950/60 text-emerald-300 border-emerald-500/40 hover:bg-emerald-900/60' },
                        { id: 'callback', label: '📅 Callback', color: 'bg-sky-950/60 text-sky-300 border-sky-500/40 hover:bg-sky-900/60' },
                        { id: 'left_voicemail', label: '📼 Voicemail', color: 'bg-indigo-950/60 text-indigo-300 border-indigo-500/40 hover:bg-indigo-900/60' },
                        { id: 'gatekeeper', label: '🛡️ Gatekeeper', color: 'bg-amber-950/60 text-amber-300 border-amber-500/40 hover:bg-amber-900/60' },
                        { id: 'no_answer', label: '📵 No Answer', color: 'bg-slate-800 text-slate-300 border-slate-700 hover:bg-slate-700' },
                        { id: 'not_interested', label: '✖️ Not Interested', color: 'bg-rose-950/60 text-rose-300 border-rose-500/40 hover:bg-rose-900/60' },
                        { id: 'dnc', label: '🚫 DNC (Suppress)', color: 'bg-red-950/80 text-red-400 border-red-500/50 hover:bg-red-900/80 col-span-2' }
                    ]" :key="disp.id">
                        <button type="button" @click="selectedDisposition = disp.id"
                            class="p-2.5 rounded-xl text-xs font-bold border transition text-center"
                            :class="[
                                disp.color,
                                selectedDisposition === disp.id ? 'ring-2 ring-indigo-400 scale-[1.02]' : 'opacity-85'
                            ]">
                            <span x-text="disp.label"></span>
                        </button>
                    </template>
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-300">Call Notes</label>
                    <textarea x-model="callNotes" rows="2" placeholder="Owner interested in mobile speed optimization, request case studies..."
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl p-2.5 text-xs text-white placeholder-slate-500 focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                </div>

                <!-- Quick Follow-up SMS Drawer (Missed Call / Follow-up) -->
                <div class="border border-slate-800/90 rounded-xl bg-slate-950/70 overflow-hidden space-y-0">
                    <button type="button" @click="smsDrawerOpen = !smsDrawerOpen"
                        class="w-full px-3 py-2 flex items-center justify-between text-left hover:bg-slate-900/50 transition">
                        <div class="flex items-center space-x-2">
                            <span class="text-sm">💬</span>
                            <span class="text-xs font-semibold text-slate-200">Send Follow-up SMS?</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded font-mono font-medium"
                                :class="sendFollowUpSms ? 'bg-indigo-500/20 text-indigo-300 border border-indigo-500/40' : 'bg-slate-800 text-slate-400'">
                                <span x-text="sendFollowUpSms ? '✓ Will Send' : 'Optional'"></span>
                            </span>
                        </div>
                        <span class="text-xs text-slate-500" x-text="smsDrawerOpen ? '▲' : '▼'"></span>
                    </button>

                    <div x-show="smsDrawerOpen" x-cloak class="p-3 border-t border-slate-800/80 space-y-2.5 bg-slate-900/40">
                        <div class="flex items-center justify-between">
                            <label class="flex items-center space-x-2 cursor-pointer">
                                <input type="checkbox" x-model="sendFollowUpSms" class="rounded border-slate-700 bg-slate-950 text-indigo-600 focus:ring-indigo-500">
                                <span class="text-xs text-slate-300 font-medium">Attach SMS when advancing</span>
                            </label>
                            <span class="text-[10px] text-slate-400">Target: <strong class="text-emerald-400 font-mono">{{ $activeContact ? $activeContact->display_phone : '' }}</strong></span>
                        </div>

                        <!-- 1-Click Templates -->
                        <div class="space-y-1">
                            <span class="text-[10px] text-slate-400 block">Quick 1-Click Templates:</span>
                            <div class="flex flex-wrap gap-1.5">
                                <button type="button" @click="setSmsTemplate('missed_call')"
                                    class="text-[10px] px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-indigo-300 border border-slate-700">
                                    📞 Missed Call
                                </button>
                                <button type="button" @click="setSmsTemplate('audit_offer')"
                                    class="text-[10px] px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-emerald-300 border border-slate-700">
                                    🚀 Free Audit
                                </button>
                                <button type="button" @click="setSmsTemplate('custom_call')"
                                    class="text-[10px] px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-amber-300 border border-slate-700">
                                    👋 Intro
                                </button>
                            </div>
                        </div>

                        <textarea x-model="smsText" rows="3" placeholder="Write custom SMS or pick preset above..."
                            class="w-full bg-slate-950 border border-slate-800 rounded-lg p-2 text-xs text-white placeholder-slate-500 focus:ring-1 focus:ring-indigo-500 focus:outline-none font-mono"></textarea>

                        <div class="flex items-center justify-between text-[11px] text-slate-400">
                            <span x-text="smsText.length + ' chars'"></span>
                            @if($activeContact)
                                <button type="button" @click="sendSmsStandalone({{ $activeContact->id }}, '{{ $activeContact->display_phone }}')"
                                    :disabled="sendingStandaloneSms || !smsText"
                                    class="text-[11px] text-indigo-400 hover:text-indigo-300 font-semibold underline disabled:opacity-40">
                                    <span x-text="sendingStandaloneSms ? 'Sending...' : 'Send SMS Now'"></span>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-2 pt-1">
                    <button type="button" @click="saveAndAdvance({{ $activeContact->id }})"
                        :disabled="savingOutcome || !selectedDisposition"
                        class="w-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-bold py-3 px-4 rounded-xl text-xs sm:text-sm shadow-lg shadow-emerald-950/40 transition active:scale-[0.98] disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center space-x-2">
                        <span x-text="savingOutcome ? 'Saving...' : (sendFollowUpSms ? '💬 Send SMS & Dial Next Lead ➔' : 'Save & Dial Next Lead ➔')"></span>
                    </button>

                    <button type="button" @click="skipLead({{ $activeContact->id }})"
                        :disabled="savingOutcome"
                        class="w-full bg-slate-800 hover:bg-slate-750 text-amber-300 font-semibold py-2.5 px-4 rounded-xl text-xs border border-amber-500/30 hover:border-amber-500/50 transition active:scale-[0.98] disabled:opacity-40 flex items-center justify-center space-x-1.5 shadow-sm"
                        title="Skip lead due to timezone mismatch or defer to call later">
                        <span>⏭️ Skip Lead (Timezone / Call Later)</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Incoming Call Modal / Overlay -->
    <div x-show="incomingModalOpen" x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md">
        <div class="bg-slate-900 border-2 border-emerald-500 rounded-3xl max-w-sm w-full p-6 text-center shadow-2xl shadow-emerald-500/20">
            <div class="w-16 h-16 rounded-full bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 flex items-center justify-center mx-auto mb-4 animate-pulse">
                <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-white">Incoming Voice Call</h3>
            <p class="text-sm font-mono text-emerald-400 mt-1" x-text="incomingCallerNumber"></p>
            <p class="text-xs text-slate-400 mt-1">Prospect is calling your Twilio number</p>

            <div class="grid grid-cols-2 gap-3 mt-6">
                <button type="button" @click="rejectIncomingCall()"
                    class="py-3 px-4 rounded-xl bg-red-600/20 hover:bg-red-600/30 text-red-400 border border-red-500/30 font-bold text-xs transition">
                    ✕ Decline
                </button>
                <button type="button" @click="acceptIncomingCall()"
                    class="py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-slate-950 font-bold text-xs shadow-lg shadow-emerald-600/30 transition flex items-center justify-center space-x-1.5">
                    <span>✓ Answer</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Twilio Setup Modal -->
    <div x-show="settingsModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="settingsModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 sm:p-7 max-w-lg w-full shadow-2xl space-y-5">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div class="flex items-center space-x-2">
                    <span class="text-xl">⚙️</span>
                    <h3 class="text-base font-bold text-white">Twilio Voice & Dialer Credentials</h3>
                </div>
                <button type="button" @click="settingsModalOpen = false" class="text-slate-400 hover:text-white">&times;</button>
            </div>

            <p class="text-xs text-slate-400 leading-relaxed">
                Enter your Twilio API credentials to enable WebRTC browser calling to USA phone numbers.
            </p>

            <div class="p-3 bg-indigo-950/40 border border-indigo-500/25 rounded-xl text-[11px] text-indigo-300 leading-relaxed flex items-start space-x-2">
                <span class="text-base shrink-0">🚀</span>
                <div>
                    <strong class="text-indigo-200">1-Click Auto Provisioning:</strong> You only need to enter <strong>Account SID</strong>, <strong>Auth Token</strong>, and your <strong>Purchased Caller ID</strong>. You can leave API Key and TwiML App blank—saving will automatically create and configure them via Twilio REST API!
                </div>
            </div>

            <form action="{{ route('dialer.settings') }}" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Twilio Account SID (AC...)</label>
                    <input type="text" name="twilio_account_sid" value="{{ \App\Models\SystemSetting::get('twilio_account_sid') }}" required placeholder="ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Twilio Auth Token</label>
                    <input type="password" name="twilio_auth_token" value="{{ \App\Models\SystemSetting::get('twilio_auth_token') }}" required placeholder="Auth token from Twilio console"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-300">API Key SID (SK...)</label>
                            <span class="text-[10px] text-slate-500">Auto-filled</span>
                        </div>
                        <input type="text" name="twilio_api_key_sid" value="{{ \App\Models\SystemSetting::get('twilio_api_key_sid') }}" placeholder="Leave blank to auto-generate"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-300">API Key Secret</label>
                            <span class="text-[10px] text-slate-500">Auto-filled</span>
                        </div>
                        <input type="password" name="twilio_api_key_secret" value="{{ \App\Models\SystemSetting::get('twilio_api_key_secret') }}" placeholder="Leave blank to auto-generate"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-300">TwiML App SID (AP...)</label>
                            <span class="text-[10px] text-slate-500">Auto-filled</span>
                        </div>
                        <input type="text" name="twilio_twiml_app_sid" value="{{ \App\Models\SystemSetting::get('twilio_twiml_app_sid') }}" placeholder="Leave blank to auto-generate"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Purchased US Caller ID</label>
                        <input type="text" name="twilio_caller_id" value="{{ \App\Models\SystemSetting::get('twilio_caller_id') }}" required placeholder="+12145550199"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                    </div>
                </div>

                <div class="pt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-800">
                    <div class="flex items-center space-x-2">
                        <button type="button" @click="autoGenerateKeys()" :disabled="autoGenerating"
                            class="px-3 py-2 rounded-xl text-xs font-semibold border border-indigo-700/60 bg-indigo-950/60 text-indigo-300 hover:bg-indigo-900/60 transition disabled:opacity-50">
                            <span x-text="autoGenerating ? 'Generating...' : '⚡ Auto-Generate Keys'"></span>
                        </button>
                        <button type="button" @click="testTwilio()" class="px-3 py-2 rounded-xl text-xs font-semibold border border-slate-700 bg-slate-800 text-slate-300 hover:text-white transition">
                            <span x-text="testingTwilio ? 'Testing...' : 'Test Connection'"></span>
                        </button>
                    </div>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition shadow-lg shadow-indigo-950/50">
                        Save Credentials
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Non-reactive references for Twilio WebRTC Device and Call objects
// Prevents Alpine.js Reactivity Proxy from intercepting private properties like _outbox
let twilioDeviceInstance = null;
let twilioActiveCallInstance = null;
let twilioIncomingCallInstance = null;

function dialerApp() {
    return {
        isTwilioReady: {{ $isTwilioReady ? 'true' : 'false' }},
        isDeviceReady: false,
        settingsModalOpen: false,
        testingTwilio: false,
        autoGenerating: false,
        manualMode: {{ $activeContact ? 'false' : 'true' }},
        manualNumber: '',
        callMode: 'webrtc', // 'webrtc' or 'cloud'
        keypadOpen: false,
        dtmfHistory: '',
        callState: 'idle', // idle, connecting, ringing, connected, ended
        statusText: 'Softphone Ready',
        timerInterval: null,
        durationSeconds: 0,
        formattedDuration: '00:00',
        isMuted: false,
        activeCallSid: null,
        selectedDisposition: '',
        callNotes: '',
        callbackTime: '',
        savingOutcome: false,
        smsDrawerOpen: false,
        sendFollowUpSms: false,
        smsText: @json('Hi ' . ($activeContact ? ($activeContact->first_name ?: 'there') : 'there') . ', just tried giving you a quick call regarding ' . ($activeContact ? ($activeContact->company ?: 'your website') : 'your website') . '. Let me know if you would like a quick 2-min breakdown!'),
        sendingStandaloneSms: false,
        manualTab: 'call', // 'call' or 'sms'
        manualSmsText: 'Hello! Just reaching out to connect. Let me know if you would like a quick breakdown of your website and local search rank!',
        sendingManualSms: false,
        incomingModalOpen: false,
        incomingCallerNumber: '',
        statusPollInterval: null,

        async init() {
            if (this.isTwilioReady) {
                await this.initTwilioDevice();
            }
        },

        async initTwilioDevice() {
            if (twilioDeviceInstance) {
                this.isDeviceReady = true;
                return true;
            }

            try {
                // Wait for Twilio SDK if loading
                let retries = 0;
                while ((!window.Twilio || !window.Twilio.Device) && retries < 25) {
                    await new Promise(r => setTimeout(r, 100));
                    retries++;
                }

                if (!window.Twilio || !window.Twilio.Device) {
                    console.error('Twilio Voice SDK not loaded yet');
                    this.statusText = 'Audio SDK loading error';
                    return false;
                }

                const res = await fetch('{{ route('dialer.token') }}');
                const data = await res.json();
                if (!data.success) {
                    console.warn('Twilio Token Error:', data.error);
                    this.statusText = 'Token error: ' + (data.error || 'Check settings');
                    return false;
                }

                twilioDeviceInstance = new Twilio.Device(data.token, {
                    codecPreferences: ['opus', 'pcmu'],
                    enableRingingState: true
                });

                this.isDeviceReady = true;

                twilioDeviceInstance.on('registered', () => {
                    this.statusText = 'Softphone Ready (US PSTN)';
                    try {
                        if (twilioDeviceInstance.audio && twilioDeviceInstance.audio.speakerDevices) {
                            twilioDeviceInstance.audio.speakerDevices.set('default').catch(() => {});
                        }
                    } catch (e) {}
                });

                twilioDeviceInstance.on('incoming', (call) => {
                    twilioIncomingCallInstance = call;
                    this.incomingCallerNumber = (call.parameters && call.parameters.From) ? call.parameters.From : 'Unknown Caller';
                    this.incomingModalOpen = true;
                    this.statusText = 'Incoming Call from ' + this.incomingCallerNumber;

                    call.on('disconnect', () => {
                        this.incomingModalOpen = false;
                        twilioIncomingCallInstance = null;
                        this.onCallEnded('Incoming Call Ended');
                    });

                    call.on('cancel', () => {
                        this.incomingModalOpen = false;
                        twilioIncomingCallInstance = null;
                        this.statusText = 'Missed Incoming Call';
                    });
                });

                twilioDeviceInstance.on('error', (err) => {
                    console.error('Twilio Device Error:', err);
                    this.statusText = 'Audio Notice: ' + (err.message || 'Check microphone');
                });

                try {
                    await twilioDeviceInstance.register();
                } catch (regErr) {
                    console.warn('Twilio register notice:', regErr);
                }

                return true;
            } catch (e) {
                console.error('Twilio init failed:', e);
                return false;
            }
        },

        async acceptIncomingCall() {
            if (twilioIncomingCallInstance) {
                // Resume browser AudioContext
                try {
                    const actx = twilioDeviceInstance?.audio?._audioContext || new (window.AudioContext || window.webkitAudioContext)();
                    if (actx && actx.state === 'suspended') await actx.resume();
                } catch (e) {}

                twilioActiveCallInstance = twilioIncomingCallInstance;
                twilioIncomingCallInstance = null;
                this.incomingModalOpen = false;
                this.callState = 'connected';
                this.statusText = 'Connected • In-Call';

                // Ensure remote audio plays through speakers
                twilioActiveCallInstance.on('audio', (remoteAudio) => {
                    console.log('Incoming remote audio stream attached:', remoteAudio);
                    if (remoteAudio) {
                        remoteAudio.autoplay = true;
                        remoteAudio.volume = 1.0;
                        if (!remoteAudio.parentElement) {
                            remoteAudio.style.display = 'none';
                            document.body.appendChild(remoteAudio);
                        }
                        remoteAudio.play().catch(e => console.warn('Audio play notice:', e));
                    }
                });

                twilioActiveCallInstance.accept();
                this.startTimer();
                this.activeCallSid = (twilioActiveCallInstance.parameters && twilioActiveCallInstance.parameters.CallSid) ? twilioActiveCallInstance.parameters.CallSid : null;
            }
        },

        rejectIncomingCall() {
            if (twilioIncomingCallInstance) {
                twilioIncomingCallInstance.reject();
                twilioIncomingCallInstance = null;
                this.incomingModalOpen = false;
                this.statusText = 'Call Declined';
            }
        },

        appendDigit(digit) {
            this.manualNumber = (this.manualNumber || '') + digit;
            if (twilioActiveCallInstance && this.callState === 'connected') {
                twilioActiveCallInstance.sendDigits(digit);
            }
        },

        deleteDigit() {
            if (this.manualNumber && this.manualNumber.length > 0) {
                this.manualNumber = this.manualNumber.slice(0, -1);
            }
        },

        async startTargetCall(toNumber) {
            if (this.callMode === 'cloud') {
                await this.startCloudCall(toNumber);
            } else {
                await this.startCall(toNumber);
            }
        },

        async startCall(toNumber) {
            if (!toNumber) {
                alert('No phone number available.');
                return;
            }

            let cleanNumber = String(toNumber).replace(/[^\d+]/g, '');
            if (!cleanNumber.startsWith('+')) {
                cleanNumber = (cleanNumber.length === 10) ? '+1' + cleanNumber : '+' + cleanNumber;
            }

            this.callState = 'connecting';
            this.statusText = 'Connecting to ' + cleanNumber + '...';
            this.durationSeconds = 0;
            this.formattedDuration = '00:00';

            // Chrome Autoplay Policy: Resume Web Audio Context on user click
            try {
                if (window.AudioContext || window.webkitAudioContext) {
                    const actx = twilioDeviceInstance?.audio?._audioContext || new (window.AudioContext || window.webkitAudioContext)();
                    if (actx && actx.state === 'suspended') {
                        await actx.resume();
                    }
                }
            } catch (e) {
                console.warn('AudioContext resume notice:', e);
            }

            // Ensure audio device is initialized
            if (!twilioDeviceInstance && this.isTwilioReady) {
                this.statusText = 'Initializing Audio Device...';
                await this.initTwilioDevice();
            }

            try {
                if (twilioDeviceInstance) {
                    twilioActiveCallInstance = await twilioDeviceInstance.connect({
                        params: { To: cleanNumber }
                    });

                    // Ensure remote speaker audio is routed and playing
                    twilioActiveCallInstance.on('audio', (remoteAudio) => {
                        console.log('Remote audio track received:', remoteAudio);
                        if (remoteAudio) {
                            remoteAudio.autoplay = true;
                            remoteAudio.volume = 1.0;
                            if (!remoteAudio.parentElement) {
                                remoteAudio.style.display = 'none';
                                document.body.appendChild(remoteAudio);
                            }
                            remoteAudio.play().catch(e => console.warn('Audio play auto-resume note:', e));
                        }
                    });

                    twilioActiveCallInstance.on('ringing', () => {
                        this.callState = 'ringing';
                        this.statusText = 'Ringing prospect...';
                    });

                    twilioActiveCallInstance.on('accept', () => {
                        this.callState = 'connected';
                        this.statusText = 'Connected (In-Call)';
                        this.startTimer();
                        this.activeCallSid = twilioActiveCallInstance.parameters ? twilioActiveCallInstance.parameters.CallSid : null;
                    });

                    twilioActiveCallInstance.on('disconnect', () => {
                        twilioActiveCallInstance = null;
                        this.onCallEnded();
                    });

                    twilioActiveCallInstance.on('cancel', () => {
                        twilioActiveCallInstance = null;
                        this.onCallEnded();
                    });

                    twilioActiveCallInstance.on('reject', () => {
                        twilioActiveCallInstance = null;
                        this.onCallEnded('Call Busy / Rejected');
                    });
                } else {
                    this.callState = 'idle';
                    this.statusText = 'Softphone not ready';
                    alert('⚠️ Browser Softphone not ready yet. Please ensure microphone access is allowed in your browser, then click Call again.');
                }
            } catch (err) {
                console.error('Call failed:', err);
                this.callState = 'idle';
                this.statusText = 'Call failed: ' + (err.message || 'Microphone blocked');
            }
        },

        async startCloudCall(toNumber) {
            if (!toNumber) {
                alert('Please enter a target phone number.');
                return;
            }

            let cleanNumber = String(toNumber).replace(/[^\d+]/g, '');
            if (!cleanNumber.startsWith('+')) {
                cleanNumber = (cleanNumber.length === 10) ? '+1' + cleanNumber : '+' + cleanNumber;
            }

            this.callState = 'connecting';
            this.statusText = 'Dialing ' + cleanNumber + '...';
            this.durationSeconds = 0;
            this.formattedDuration = '00:00';

            try {
                const res = await fetch('{{ route('dialer.direct-call') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ phone: cleanNumber })
                });

                const data = await res.json();
                if (data.success && data.call_sid) {
                    this.activeCallSid = data.call_sid;
                    this.statusText = 'Calling Phone... (Ringing)';
                    this.startStatusPolling(data.call_sid);
                } else {
                    this.callState = 'idle';
                    this.statusText = 'Call failed: ' + (data.error || 'Error');
                    alert('❌ Call Error: ' + (data.error || 'Please check Twilio settings.'));
                }
            } catch (e) {
                this.callState = 'idle';
                this.statusText = 'Call trigger error';
                alert('Call trigger failed: ' + e.message);
            }
        },

        startStatusPolling(callSid) {
            this.stopStatusPolling();
            this.statusPollInterval = setInterval(async () => {
                if (!this.activeCallSid || this.callState === 'idle' || this.callState === 'ended') {
                    this.stopStatusPolling();
                    return;
                }

                try {
                    const res = await fetch('/dialer/call-status/' + callSid);
                    const data = await res.json();
                    if (!data || !data.success) return;

                    const status = data.status; // queued, ringing, in-progress, completed, busy, no-answer, canceled, failed

                    if (status === 'ringing') {
                        this.callState = 'ringing';
                        this.statusText = 'Phone Ringing...';
                    } else if (status === 'in-progress') {
                        if (this.callState !== 'connected') {
                            this.callState = 'connected';
                            this.statusText = 'Connected • Speaking';
                            this.startTimer();
                        }
                    } else if (['completed', 'busy', 'no-answer', 'canceled', 'failed'].includes(status)) {
                        this.stopStatusPolling();
                        if (data.duration && data.duration > 0) {
                            this.durationSeconds = data.duration;
                            const mins = String(Math.floor(this.durationSeconds / 60)).padStart(2, '0');
                            const secs = String(this.durationSeconds % 60).padStart(2, '0');
                            this.formattedDuration = mins + ':' + secs;
                        }
                        const reasonMap = {
                            'completed': 'Call Completed (' + this.formattedDuration + ')',
                            'busy': 'Line Busy',
                            'no-answer': 'No Answer',
                            'canceled': 'Call Ended / Cut',
                            'failed': 'Call Failed'
                        };
                        this.onCallEnded(reasonMap[status] || 'Call Ended');
                    }
                } catch (e) {
                    console.warn('Status poll notice:', e);
                }
            }, 1500);
        },

        stopStatusPolling() {
            if (this.statusPollInterval) {
                clearInterval(this.statusPollInterval);
                this.statusPollInterval = null;
            }
        },

        async hangupCall() {
            if (twilioActiveCallInstance) {
                try { twilioActiveCallInstance.disconnect(); } catch (e) {}
                twilioActiveCallInstance = null;
            }
            if (this.activeCallSid) {
                try {
                    await fetch('{{ route('dialer.end-call') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ call_sid: this.activeCallSid })
                    });
                } catch (e) {}
            }
            this.stopStatusPolling();
            this.onCallEnded('Call Hangup by User');
        },

        onCallEnded(customReason) {
            twilioActiveCallInstance = null;
            this.keypadOpen = false;
            this.dtmfHistory = '';
            this.stopStatusPolling();
            this.stopTimer();
            this.callState = 'ended';
            this.statusText = customReason || 'Call Ended • Select Outcome';

            // Smart auto-preset: if no one picked up (duration is 0), auto-select "No Answer"
            if (!this.selectedDisposition && this.durationSeconds === 0) {
                this.selectedDisposition = 'no_answer';
            }

            // Auto-record call in background so it immediately appears in Call History
            const currentNumber = this.manualNumber || @json($activeContact?->display_phone ?? '');
            if (currentNumber) {
                fetch('{{ route('dialer.manual-log') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        phone: currentNumber,
                        disposition: this.selectedDisposition || (this.durationSeconds > 0 ? 'connected' : 'no_answer'),
                        duration_seconds: this.durationSeconds,
                        call_sid: this.activeCallSid,
                        notes: customReason || (this.durationSeconds > 0 ? `WebRTC Live Call (${this.formattedDuration})` : 'No Answer')
                    })
                }).catch(() => {});
            }
        },

        toggleMute() {
            if (twilioActiveCallInstance) {
                this.isMuted = !this.isMuted;
                twilioActiveCallInstance.mute(this.isMuted);
            }
        },

        sendDtmf(digit) {
            if (twilioActiveCallInstance && this.callState === 'connected') {
                twilioActiveCallInstance.sendDigits(String(digit));
                this.dtmfHistory += String(digit);
            }
        },

        startTimer() {
            this.stopTimer();
            this.durationSeconds = 0;
            this.timerInterval = setInterval(() => {
                this.durationSeconds++;
                const mins = String(Math.floor(this.durationSeconds / 60)).padStart(2, '0');
                const secs = String(this.durationSeconds % 60).padStart(2, '0');
                this.formattedDuration = mins + ':' + secs;
            }, 1000);
        },

        stopTimer() {
            if (this.timerInterval) {
                clearInterval(this.timerInterval);
                this.timerInterval = null;
            }
        },

        setSmsTemplate(type) {
            const name = @json($activeContact ? ($activeContact->first_name ?: "Doctor") : "Doctor");
            const company = @json($activeContact ? ($activeContact->company ?: "your clinic") : "your clinic");
            if (type === 'missed_call') {
                this.smsText = `Hi ${name}, just tried giving your office a quick call regarding ${company}'s Google Maps rank. Open to a 2-min breakdown?`;
            } else if (type === 'audit_offer') {
                this.smsText = `Hi ${name}, we ran a complimentary website & SEO audit for ${company}. Let me know if I can text or email you the report!`;
            } else if (type === 'custom_call') {
                this.smsText = `Hi ${name}, sorry I missed you just now. Would love to connect briefly regarding ${company}. What time suits you best?`;
            }
            this.sendFollowUpSms = true;
            this.smsDrawerOpen = true;
        },

        async sendSmsStandalone(contactId, phone) {
            if (!this.smsText) {
                alert('Please enter SMS text.');
                return;
            }
            this.sendingStandaloneSms = true;
            try {
                const res = await fetch('{{ route('dialer.send-sms') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        contact_id: contactId,
                        phone: phone,
                        message: this.smsText
                    })
                });
                const data = await res.json();
                if (data.success) {
                    alert('✅ SMS sent successfully to ' + phone);
                    this.callNotes = (this.callNotes ? this.callNotes + '\n' : '') + '[Direct SMS sent: ' + this.smsText + ']';
                } else {
                    alert('❌ SMS Error: ' + (data.error || 'Failed to send'));
                }
            } catch (e) {
                alert('SMS trigger failed: ' + e.message);
            }
            this.sendingStandaloneSms = false;
        },

        setManualSmsTemplate(type) {
            if (type === 'missed_call') {
                this.manualSmsText = 'Hi, just tried giving you a quick call regarding your local search presence. Open to a brief 2-min breakdown?';
            } else if (type === 'free_audit') {
                this.manualSmsText = 'Hello! We ran a complimentary website & local SEO audit for your business. Let me know if I can text or email you the report!';
            } else if (type === 'intro') {
                this.manualSmsText = 'Hi, reaching out regarding your business visibility and ranking. What is the best day this week to connect briefly?';
            } else if (type === 'test') {
                this.manualSmsText = 'Hello from InstaReach! This is a verified test SMS sent via Twilio Programmable Messaging API.';
            }
        },

        async sendDirectManualSms() {
            if (!this.manualNumber) {
                alert('Please enter a target phone number first.');
                return;
            }
            if (!this.manualSmsText.trim()) {
                alert('Please enter your SMS message.');
                return;
            }

            this.sendingManualSms = true;
            try {
                const res = await fetch('{{ route('dialer.send-sms') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        phone: this.manualNumber,
                        message: this.manualSmsText.trim()
                    })
                });

                const data = await res.json();
                if (data.success) {
                    alert('✅ SMS successfully sent to ' + this.manualNumber + ' via Twilio!');
                    this.callNotes = (this.callNotes ? this.callNotes + '\n' : '') + '[Manual Direct SMS Sent: ' + this.manualSmsText.trim() + ']';
                    this.selectedDisposition = 'callback';
                } else {
                    alert('❌ Twilio SMS Error: ' + (data.error || 'Failed to send SMS.'));
                }
            } catch (e) {
                alert('Failed to send SMS: ' + e.message);
            }
            this.sendingManualSms = false;
        },

        async saveAndAdvance(contactId) {
            if (!this.selectedDisposition) {
                alert('Please select a call disposition outcome first.');
                return;
            }

            this.savingOutcome = true;
            try {
                const res = await fetch('/dialer/contacts/' + contactId + '/disposition', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        disposition: this.selectedDisposition,
                        notes: this.callNotes,
                        callback_at: this.callbackTime || null,
                        duration_seconds: this.durationSeconds,
                        twilio_call_sid: this.activeCallSid,
                        list_id: '{{ $selectedListId }}',
                        queue_filter: '{{ $queueFilter ?? "all" }}',
                        send_sms: this.sendFollowUpSms ? 1 : 0,
                        sms_body: this.smsText
                    })
                });

                const data = await res.json();
                if (data.success) {
                    if (data.has_next && data.next_contact_id) {
                        window.location.href = '{{ route('dialer.index') }}?contact_id=' + data.next_contact_id + '&list_id={{ $selectedListId }}&queue_filter={{ $queueFilter ?? "all" }}';
                    } else {
                        window.location.href = '{{ route('dialer.index') }}?list_id={{ $selectedListId }}&queue_filter={{ $queueFilter ?? "all" }}';
                    }
                } else {
                    alert(data.error || 'Failed to save outcome.');
                }
            } catch (e) {
                alert('Failed to save disposition: ' + e.message);
            }
            this.savingOutcome = false;
        },

        async skipLead(contactId, reason = 'Timezone Mismatch / Call Later') {
            this.savingOutcome = true;
            try {
                const res = await fetch('/dialer/contacts/' + contactId + '/skip', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        reason: reason,
                        list_id: '{{ $selectedListId }}',
                        queue_filter: '{{ $queueFilter ?? "all" }}'
                    })
                });

                const data = await res.json();
                if (data.success) {
                    if (data.has_next && data.next_contact_id) {
                        window.location.href = '{{ route('dialer.index') }}?contact_id=' + data.next_contact_id + '&list_id={{ $selectedListId }}&queue_filter={{ $queueFilter ?? "all" }}';
                    } else {
                        window.location.href = '{{ route('dialer.index') }}?list_id={{ $selectedListId }}&queue_filter={{ $queueFilter ?? "all" }}';
                    }
                } else {
                    alert('Could not skip lead: ' + (data.error || 'Server error'));
                }
            } catch (e) {
                alert('Skip failed: ' + e.message);
            }
            this.savingOutcome = false;
        },

        async saveManualCallLog() {
            if (!this.manualNumber) {
                alert('Please enter a phone number first.');
                return;
            }
            if (!this.selectedDisposition) {
                alert('Please select a call disposition outcome first.');
                return;
            }

            this.savingOutcome = true;
            try {
                const res = await fetch('{{ route('dialer.manual-log') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        phone: this.manualNumber,
                        disposition: this.selectedDisposition,
                        notes: this.callNotes,
                        duration_seconds: this.durationSeconds,
                        twilio_call_sid: this.activeCallSid,
                    })
                });

                const data = await res.json();
                if (data.success) {
                    alert('✓ Manual Call Logged Successfully to History!');
                    this.selectedDisposition = '';
                    this.callNotes = '';
                    this.callState = 'idle';
                    this.statusText = 'Softphone Ready (US PSTN)';
                    this.formattedDuration = '00:00';
                } else {
                    alert(data.error || 'Failed to save manual log.');
                }
            } catch (e) {
                alert('Failed to save manual call log.');
            }
            this.savingOutcome = false;
        },

        async testTwilio() {
            this.testingTwilio = true;
            try {
                const sidInput = document.querySelector('input[name="twilio_account_sid"]');
                const tokenInput = document.querySelector('input[name="twilio_auth_token"]');
                const accountSid = sidInput ? sidInput.value.trim() : '';
                const authToken = tokenInput ? tokenInput.value.trim() : '';

                const url = new URL('{{ route('dialer.test-connection') }}');
                if (accountSid && authToken) {
                    url.searchParams.set('account_sid', accountSid);
                    url.searchParams.set('auth_token', authToken);
                }

                const res = await fetch(url.toString());
                const data = await res.json();
                if (data.success) {
                    alert('✓ Twilio Connection Successful!\nAccount: ' + data.account_name + '\nStatus: ' + data.status);
                } else {
                    alert('❌ Twilio Connection Failed: ' + data.error);
                }
            } catch (e) {
                alert('Connection test failed.');
            }
            this.testingTwilio = false;
        },

        async autoGenerateKeys() {
            const sidInput = document.querySelector('input[name="twilio_account_sid"]');
            const tokenInput = document.querySelector('input[name="twilio_auth_token"]');
            const accountSid = sidInput ? sidInput.value.trim() : '';
            const authToken = tokenInput ? tokenInput.value.trim() : '';

            if (!accountSid || !authToken) {
                alert('Please enter your Twilio Account SID and Auth Token first.');
                return;
            }

            this.autoGenerating = true;
            try {
                const res = await fetch('{{ route('dialer.settings.autoprovision') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ account_sid: accountSid, auth_token: authToken })
                });
                const data = await res.json();
                if (data.success) {
                    if (document.querySelector('input[name="twilio_api_key_sid"]')) {
                        document.querySelector('input[name="twilio_api_key_sid"]').value = data.api_key_sid || '';
                    }
                    if (document.querySelector('input[name="twilio_api_key_secret"]')) {
                        document.querySelector('input[name="twilio_api_key_secret"]').value = data.api_key_secret || '';
                    }
                    if (document.querySelector('input[name="twilio_twiml_app_sid"]')) {
                        document.querySelector('input[name="twilio_twiml_app_sid"]').value = data.twiml_app_sid || '';
                    }
                    alert('✓ Success! API Key & TwiML App generated and filled automatically via Twilio API.');
                } else {
                    alert('❌ Auto-generation failed: ' + (data.error || 'Please check your Account SID and Auth Token.'));
                }
            } catch (e) {
                alert('Auto-generation failed: ' + e.message);
            }
            this.autoGenerating = false;
        }
    };
}
</script>
@endsection
