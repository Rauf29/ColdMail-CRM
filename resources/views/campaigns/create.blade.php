@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto space-y-7" x-data="{
    campaignMode: 'standard',
    showVariableToast: null,
    aiFollowUps: [
        { delay_days: 3 },
        { delay_days: 4 }
    ],
    addAiFollowUp() {
        this.aiFollowUps.push({ delay_days: 4 });
    },
    removeAiFollowUp(idx) {
        this.aiFollowUps.splice(idx, 1);
    },
    steps: [
        { subject: '', subject_b: '', body: '', delay_days: 0 },
        { subject: '', subject_b: '', body: '', delay_days: 3 }
    ],
    selectedListId: '',
    listDataMap: {{ Js::from($listVariables ?? []) }},
    savedTemplates: {{ Js::from($templates ?? []) }},
    activeStepIndex: 0,
    testModalOpen: false,
    testMailboxId: '{{ $mailboxes->first()?->id }}',
    testRecipient: '',
    testSubject: '',
    testBody: '',
    aiModalOpen: false,
    aiOffer: '',
    aiAudience: '',
    aiLoading: false,
    delivReport: null,
    delivLoading: false,

    loadTemplate(tplId) {
        const tpl = this.savedTemplates.find(t => String(t.id) === String(tplId));
        if (!tpl) return;
        this.steps[this.activeStepIndex].subject = tpl.subject;
        this.steps[this.activeStepIndex].body = tpl.body;
    },

    async runAiWriter() {
        if (!this.aiOffer || !this.aiAudience) { alert('Please enter your offer and target audience.'); return; }
        this.aiLoading = true;
        try {
            const res = await fetch('{{ route('ai.generate-sequence') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ offer: this.aiOffer, audience: this.aiAudience, variables: this.currentVariables })
            });
            const data = await res.json();
            if (data.success) {
                this.steps[this.activeStepIndex].subject = data.subject;
                this.steps[this.activeStepIndex].body = data.body;
                this.aiModalOpen = false;
            } else {
                alert(data.error || 'AI generation failed');
            }
        } catch (e) {
            alert('AI request failed');
        }
        this.aiLoading = false;
    },

    async checkDeliverability() {
        const s = this.steps[this.activeStepIndex];
        this.delivLoading = true;
        try {
            const res = await fetch('{{ route('campaigns.check-deliverability') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ subject: s.subject, body: s.body, variables: this.currentVariables })
            });
            this.delivReport = await res.json();
        } catch (e) {
            alert('Deliverability check failed');
        }
        this.delivLoading = false;
    },
    
    get currentVariables() {
        if (this.selectedListId && this.listDataMap[this.selectedListId]) {
            return this.listDataMap[this.selectedListId].variables || ['email', 'first_name', 'company'];
        }
        return ['email', 'first_name', 'last_name', 'company', 'website'];
    },

    get samplePreview() {
        if (this.selectedListId && this.listDataMap[this.selectedListId]) {
            return this.listDataMap[this.selectedListId].sample || {};
        }
        return {};
    },

    insertVariable(varName, targetField = 'body', stepIdx = null) {
        const idx = stepIdx !== null ? stepIdx : this.activeStepIndex;
        this.activeStepIndex = idx;
        const textToInsert = '{{ ' + varName + ' }}';

        if (targetField === 'subject') {
            const el = document.getElementById('step_subject_' + idx);
            if (el && typeof el.selectionStart === 'number') {
                const start = el.selectionStart;
                const end = el.selectionEnd;
                const current = this.steps[idx].subject || '';
                this.steps[idx].subject = current.substring(0, start) + textToInsert + current.substring(end);
                this.$nextTick(() => {
                    el.focus();
                    el.setSelectionRange(start + textToInsert.length, start + textToInsert.length);
                });
            } else {
                this.steps[idx].subject = (this.steps[idx].subject ? this.steps[idx].subject + ' ' : '') + textToInsert;
            }
        } else {
            const el = document.getElementById('step_body_' + idx);
            if (el && typeof el.selectionStart === 'number') {
                const start = el.selectionStart;
                const end = el.selectionEnd;
                const current = this.steps[idx].body || '';
                this.steps[idx].body = current.substring(0, start) + textToInsert + current.substring(end);
                this.$nextTick(() => {
                    el.focus();
                    el.setSelectionRange(start + textToInsert.length, start + textToInsert.length);
                });
            } else {
                this.steps[idx].body = (this.steps[idx].body ? this.steps[idx].body + '\n' : '') + textToInsert;
            }
        }

        this.showVariableToast = varName;
        setTimeout(() => {
            if (this.showVariableToast === varName) {
                this.showVariableToast = null;
            }
        }, 2200);
    },

    addStep() {
        this.steps.push({ subject: '', body: '', delay_days: 3 });
    },
    removeStep(index) {
        if (this.steps.length > 1) {
            this.steps.splice(index, 1);
        }
    },
    openTestModal(stepIndex) {
        this.testSubject = this.steps[stepIndex].subject || (stepIndex > 0 ? ('Re: ' + this.steps[0].subject) : '');
        this.testBody = this.steps[stepIndex].body;
        this.testModalOpen = true;
    }
}">
    <!-- Header -->
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm flex items-center justify-between">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">Create Outreach Campaign</h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Configure sender pool, enroll audience list, and build personalized cold sequences.</p>
        </div>
        <a href="{{ route('campaigns.index') }}" class="text-xs text-slate-400 hover:text-white px-3 py-1.5 rounded-lg border border-slate-800 bg-slate-900 transition">
            Cancel
        </a>
    </div>

    @if($mailboxes->isEmpty())
        <div class="bg-amber-950/20 border border-amber-500/30 p-8 rounded-2xl text-center backdrop-blur-md">
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-400 flex items-center justify-center mx-auto mb-3 border border-amber-500/20">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </div>
            <h3 class="text-base font-bold text-white">No Connected Mailboxes Available</h3>
            <p class="text-slate-400 text-xs max-w-md mx-auto mt-1 mb-5">You must connect at least one active Gmail or Webmail account before creating an outreach campaign.</p>
            <a href="{{ route('mailboxes.index') }}" class="inline-flex items-center space-x-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                <span>Go to Mailboxes Page</span>
                <span>&rarr;</span>
            </a>
        </div>
    @else
        <form action="{{ route('campaigns.store') }}" method="POST" class="space-y-6">
            @csrf

            <!-- Section 1: Campaign Infrastructure & Audience -->
            <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-5 shadow-sm">
                <div class="flex items-center space-x-2 border-b border-slate-800/80 pb-3">
                    <span class="w-6 h-6 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-xs font-bold font-mono">1</span>
                    <h2 class="text-sm font-bold text-white tracking-tight">Campaign Infrastructure & Target Pool</h2>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Campaign Name</label>
                        <input type="text" name="name" required placeholder="e.g. Dental Clinics Outreach - US"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Sending Timezone</label>
                        <select name="timezone" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition">
                            <option value="Asia/Dhaka">Asia/Dhaka (GMT+6)</option>
                            <option value="America/New_York" selected>America/New_York (EST)</option>
                            <option value="America/Chicago">America/Chicago (CST)</option>
                            <option value="America/Los_Angeles">America/Los_Angeles (PST)</option>
                            <option value="Europe/London">Europe/London (GMT)</option>
                            <option value="UTC">UTC</option>
                        </select>
                    </div>
                </div>

                <!-- Sending Window & Schedule Days -->
                <div class="bg-slate-950/60 p-4 rounded-xl border border-slate-850 space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="block text-xs font-semibold text-slate-300">Sending Schedule & Time Windows</label>
                        <span class="text-[11px] text-slate-500">Emails dispatch only during allowed hours in campaign timezone</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="flex items-center space-x-2">
                            <div class="w-1/2">
                                <span class="text-[11px] text-slate-400 block mb-1">Start Time</span>
                                <input type="time" name="sending_window_start" value="09:00"
                                    class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-white font-mono">
                            </div>
                            <div class="w-1/2">
                                <span class="text-[11px] text-slate-400 block mb-1">End Time</span>
                                <input type="time" name="sending_window_end" value="18:00"
                                    class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-white font-mono">
                            </div>
                        </div>

                        <div>
                            <span class="text-[11px] text-slate-400 block mb-1.5">Sending Days</span>
                            <div class="flex items-center space-x-2 text-xs">
                                @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dNum => $dName)
                                    <label class="flex items-center space-x-1 cursor-pointer">
                                        <input type="checkbox" name="sending_days[]" value="{{ $dNum }}" {{ $dNum <= 5 ? 'checked' : '' }}
                                            class="rounded bg-slate-900 border-slate-750 text-indigo-600 focus:ring-indigo-500">
                                        <span class="text-[11px] text-slate-300">{{ $dName }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sender Mailbox Pool Selection -->
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-semibold text-slate-300">Sender Mailbox Pool (Rotating Accounts)</label>
                        <span class="text-[11px] text-slate-500">Recipients are locked to their sender on Step 1</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 bg-slate-950/60 p-3 rounded-xl border border-slate-850 max-h-48 overflow-y-auto">
                        @foreach($mailboxes as $m)
                            <label class="flex items-center space-x-2.5 text-xs text-slate-300 hover:text-white cursor-pointer p-2 rounded-lg hover:bg-slate-900 transition">
                                <input type="checkbox" name="mailboxes[]" value="{{ $m->id }}" checked class="rounded bg-slate-900 border-slate-750 text-indigo-600 focus:ring-indigo-500">
                                <span class="truncate font-medium">{{ $m->email_address }}</span>
                                <span class="text-[10px] text-indigo-400 font-mono">({{ $m->effective_daily_limit }}/day)</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <!-- Enroll Contact List -->
                <div class="space-y-2">
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Enroll Lead Audience List</label>
                    <select name="contact_list_id" x-model="selectedListId" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition">
                        <option value="">-- Enroll leads later / Manual enrollment --</option>
                        @foreach($contactLists as $list)
                            <option value="{{ $list->id }}">{{ $list->name }} ({{ $list->contacts_count }} leads)</option>
                        @endforeach
                    </select>
                    <label x-show="selectedListId !== ''" x-cloak class="flex items-center space-x-2 text-xs text-slate-300 cursor-pointer pt-1">
                        <input type="checkbox" name="auto_enroll" value="1" class="rounded bg-slate-900 border-slate-750 text-indigo-600 focus:ring-indigo-500">
                        <span>Auto-enroll any future CSV leads added to this list while campaign is running</span>
                    </label>
                </div>
            </div>

            <!-- Section 2: Campaign Strategy & Outreach Mode -->
            <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800/80 pb-3">
                    <div class="flex items-center space-x-2">
                        <span class="w-6 h-6 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-xs font-bold font-mono">2</span>
                        <h2 class="text-sm font-bold text-white tracking-tight">Campaign Strategy & Outreach Mode</h2>
                    </div>
                    <span class="text-[11px] font-mono px-2.5 py-0.5 rounded-full uppercase font-bold"
                        :class="campaignMode === 'standard' ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' : 'bg-violet-500/15 text-violet-300 border border-violet-500/30'"
                        x-text="campaignMode === 'standard' ? 'Selected: Standard Template Mode' : 'Selected: 1-to-1 AI Personalization'"></span>
                </div>

                <!-- 2 Clear, Distinct Mode Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <!-- Mode 1: Standard Template Sequence (Classic) -->
                    <div @click="campaignMode = 'standard'"
                        class="p-4 rounded-xl border cursor-pointer transition relative"
                        :class="campaignMode === 'standard' ? 'border-indigo-500 bg-indigo-950/20 ring-1 ring-indigo-500/50 shadow-md shadow-indigo-950/40' : 'border-slate-800 bg-slate-950/70 hover:border-slate-750'">
                        <div class="flex items-start justify-between">
                            <div class="flex items-center space-x-2.5">
                                <span class="w-8 h-8 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-sm">📄</span>
                                <div>
                                    <h4 class="text-xs sm:text-sm font-bold text-white">Standard Template Sequence</h4>
                                    <span class="text-[10px] text-emerald-400 font-mono font-semibold">Classic &bull; Predictable Template</span>
                                </div>
                            </div>
                            <input type="radio" name="_mode_radio" value="standard" :checked="campaignMode === 'standard'" class="text-indigo-600 focus:ring-indigo-500 mt-1">
                        </div>
                        <p class="text-xs text-slate-400 mt-2.5 leading-relaxed">
                            Classic cold outreach. Write your email template below with dynamic variables (e.g. <span class="text-indigo-300 font-mono text-[11px]">&#123;&#123; company &#125;&#125;</span>) and spintax. Fast and familiar.
                        </p>
                    </div>

                    <!-- Mode 2: 1-to-1 AI Personalization Engine -->
                    <div @click="campaignMode = 'ai_personalized'"
                        class="p-4 rounded-xl border cursor-pointer transition relative"
                        :class="campaignMode === 'ai_personalized' ? 'border-violet-500 bg-violet-950/25 ring-1 ring-violet-500/50 shadow-md shadow-violet-950/40' : 'border-slate-800 bg-slate-950/70 hover:border-slate-750'">
                        <div class="flex items-start justify-between">
                            <div class="flex items-center space-x-2.5">
                                <span class="w-8 h-8 rounded-lg bg-violet-500/15 text-violet-400 flex items-center justify-center text-sm">⚡</span>
                                <div>
                                    <h4 class="text-xs sm:text-sm font-bold text-white">1-to-1 AI Personalization Engine</h4>
                                    <span class="text-[10px] text-violet-300 font-mono font-semibold">Multi-Model AI &bull; Audit & Competitor</span>
                                </div>
                            </div>
                            <input type="radio" name="_mode_radio" value="ai_personalized" :checked="campaignMode === 'ai_personalized'" class="text-violet-600 focus:ring-violet-500 mt-1">
                        </div>
                        <p class="text-xs text-slate-400 mt-2.5 leading-relaxed">
                            AI conducts real website audits & discovers top local competitors, then crafts 100% bespoke cold emails with human-in-the-loop review studio.
                        </p>
                    </div>
                </div>

                <!-- Hidden form input -->
                <input type="hidden" name="is_ai_personalized" :value="campaignMode === 'ai_personalized' ? '1' : '0'">

                <!-- AI Engine Configuration (Only visible when AI mode is active) -->
                <div x-show="campaignMode === 'ai_personalized'" x-cloak x-transition
                    class="bg-gradient-to-r from-violet-950/30 via-slate-950 to-indigo-950/30 p-4 rounded-xl border border-violet-500/30 space-y-3 pt-3">
                    <div class="flex items-center justify-between border-b border-violet-500/20 pb-2">
                        <span class="text-xs font-bold text-violet-300 flex items-center gap-1.5">
                            <span>🤖 AI Personalization Directives</span>
                        </span>
                        <span class="text-[11px] text-violet-300/80 font-medium font-mono">100% AI Automated &bull; No Manual Templates</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <span class="text-[11px] text-slate-300 font-medium block mb-1">Service / Pitch Offered</span>
                            <input type="text" name="ai_service_pitch" value="Local SEO and Mobile Speed Optimization"
                                placeholder="e.g. Local SEO, Website Redesign, Dental Marketing"
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-white">
                        </div>
                        <div>
                            <span class="text-[11px] text-slate-300 font-medium block mb-1">Copywriting Tone</span>
                            <select name="ai_tone" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-white">
                                <option value="consultative_friendly" selected>Consultative & Friendly (Benchmark)</option>
                                <option value="direct_casual">Direct & Casual (&lt; 65 words)</option>
                                <option value="expert_technical">Technical & Precise (SEO Specialist)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <span class="text-[11px] text-slate-300 font-medium block mb-1">Master AI Directive / Prompt Instructions</span>
                            <textarea name="ai_master_prompt" rows="2" placeholder="e.g. Reference their city, Google Maps rank, and top local benchmark competitor. Keep under 80 words. End with soft low-friction CTA."
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg p-2.5 text-xs text-white font-mono">Reference their city, Google Maps rank, and top local benchmark competitor. Keep under 80 words. End with soft low-friction CTA.</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3 (Standard Mode): Dynamic Multi-Step Sequence -->
            <div x-show="campaignMode === 'standard'" x-cloak class="space-y-5">
                <!-- Sequence Power Toolbar: Templates, Gemini AI, Deliverability Check -->
                <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <select @change="loadTemplate($event.target.value); $event.target.value = ''" class="bg-slate-950 border border-slate-800 rounded-xl px-3 py-1.5 text-xs text-slate-200">
                            <option value="">📄 Load Saved Template into Active Step...</option>
                            @foreach($templates ?? [] as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ $tpl->category }})</option>
                            @endforeach
                        </select>
                        <button type="button" @click="aiModalOpen = true" class="px-3.5 py-1.5 rounded-xl bg-violet-600/20 hover:bg-violet-600 text-violet-300 hover:text-white border border-violet-500/30 text-xs font-semibold transition">
                            ✨ Write with AI Engine
                        </button>
                    </div>
                    <button type="button" @click="checkDeliverability()" :disabled="delivLoading" class="px-3.5 py-1.5 rounded-xl bg-emerald-600/15 hover:bg-emerald-600 text-emerald-400 hover:text-white border border-emerald-500/30 text-xs font-semibold transition">
                        <span x-text="delivLoading ? 'Checking...' : '🛡️ Check Deliverability Score'"></span>
                    </button>
                </div>

                <!-- Live Pre-Flight Deliverability Report -->
                <div x-show="delivReport !== null" x-cloak class="bg-slate-900/80 p-4 rounded-2xl border border-slate-800 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-2">
                            <span class="text-xs font-bold text-white">Pre-Flight Deliverability Score:</span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold font-mono"
                                :class="(delivReport?.score ?? 0) >= 80 ? 'bg-emerald-500/20 text-emerald-400' : ((delivReport?.score ?? 0) >= 60 ? 'bg-amber-500/20 text-amber-400' : 'bg-rose-500/20 text-rose-400')"
                                x-text="(delivReport?.score ?? 0) + '/100 (Grade ' + (delivReport?.grade ?? '') + ')'"></span>
                        </div>
                        <button type="button" @click="delivReport = null" class="text-xs text-slate-500 hover:text-white">&times;</button>
                    </div>
                    <template x-if="delivReport && delivReport.findings.length === 0">
                        <p class="text-xs text-emerald-400">✅ No spam triggers, broken variables, or formatting issues found!</p>
                    </template>
                    <template x-for="(f, fi) in (delivReport?.findings || [])" :key="fi">
                        <div class="text-xs p-2.5 rounded-xl bg-slate-950 border border-slate-850">
                            <span class="font-bold" :class="f.level === 'critical' ? 'text-rose-400' : 'text-amber-400'" x-text="'[' + f.level.toUpperCase() + '] ' + f.title"></span>
                            <p class="text-[11px] text-slate-400 mt-0.5" x-text="'Fix: ' + f.fix"></p>
                        </div>
                    </template>
                </div>

                <template x-for="(step, index) in steps" :key="index">
                    <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 space-y-4 shadow-sm relative"
                        @click="activeStepIndex = index"
                        :class="activeStepIndex === index ? 'ring-1 ring-indigo-500/40' : ''">
                        
                        <!-- Step Header -->
                        <div class="flex items-center justify-between border-b border-slate-800/80 pb-3">
                            <div class="flex items-center space-x-2.5">
                                <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs font-bold font-mono" x-text="index + 1"></span>
                                <h3 class="text-sm font-bold text-white tracking-tight" x-text="index === 0 ? 'Step 1 • Initial Cold Pitch' : ('Step ' + (index + 1) + ' • Automated Follow-up #' + index)"></h3>
                                <template x-if="activeStepIndex === index">
                                    <span class="text-[10px] bg-indigo-500/20 text-indigo-400 border border-indigo-500/30 px-2 py-0.5 rounded-full font-mono">Editing Active</span>
                                </template>
                            </div>

                            <div class="flex items-center space-x-2">
                                <button type="button" @click.stop="openTestModal(index)" class="px-2.5 py-1 rounded-lg text-xs font-medium border border-slate-750 bg-slate-950 text-slate-300 hover:text-white transition flex items-center space-x-1">
                                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                                    </svg>
                                    <span>Send Test</span>
                                </button>

                                <template x-if="index > 0">
                                    <button type="button" @click.stop="removeStep(index)" class="text-rose-400 hover:text-rose-300 text-xs px-2 py-1 rounded-lg hover:bg-rose-950/30 transition">
                                        Remove Step
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Delay setting for follow-ups -->
                        <template x-if="index > 0">
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300 mb-1">Wait Delay (Days after previous step)</label>
                                    <input type="number" :name="'steps[' + index + '][delay_days]'" x-model="step.delay_days" min="1" max="60" :required="campaignMode === 'standard'" :disabled="campaignMode !== 'standard'"
                                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white font-mono">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold text-slate-300 mb-1">Subject Line (Optional - Leave blank to use Re: Step 1 subject)</label>
                                    <input type="text" :name="'steps[' + index + '][subject]'" x-model="step.subject" placeholder="Leave blank for same-thread Re: subject" :disabled="campaignMode !== 'standard'"
                                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white font-mono">
                                </div>
                            </div>
                        </template>

                        <!-- Step 1 Subject + Optional A/B Subject B -->
                        <template x-if="index === 0">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label class="block text-xs font-semibold text-slate-300">Subject Line (Variant A)</label>
                                        <div class="flex items-center space-x-1 text-[10px]">
                                            <button type="button" @click.prevent="insertVariable('company', 'subject', index)" class="text-indigo-400 hover:text-white font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-800 transition">+ &#123;&#123;company&#125;&#125;</button>
                                            <button type="button" @click.prevent="insertVariable('first_name', 'subject', index)" class="text-indigo-400 hover:text-white font-mono px-1.5 py-0.5 rounded bg-slate-900 border border-slate-800 transition">+ &#123;&#123;first_name&#125;&#125;</button>
                                        </div>
                                    </div>
                                    <input :id="'step_subject_' + index" type="text" :name="'steps[' + index + '][subject]'" x-model="step.subject" :required="campaignMode === 'standard'" :disabled="campaignMode !== 'standard'" placeholder="Quick question regarding @{{ company | your company }}"
                                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-400 mb-1.5">Subject Line B (Optional A/B Test)</label>
                                    <input type="text" :name="'steps[' + index + '][subject_b]'" x-model="step.subject_b" placeholder="Leave blank for single subject" :disabled="campaignMode !== 'standard'"
                                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition">
                                </div>
                            </div>
                        </template>

                        <!-- Body Template & Variables Helper -->
                        <div>
                            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-1 mb-1.5">
                                <label class="block text-xs font-semibold text-slate-300">Email Body Template</label>
                                <div class="text-[11px] text-slate-400 font-mono flex items-center space-x-1.5">
                                    <span class="text-violet-400">&#123;Hi|Hello|Hey&#125; Spintax supported</span>
                                </div>
                            </div>

                            <!-- Dedicated Variable Insert Toolbar right on top of textarea! -->
                            <div class="bg-slate-950/90 px-3 py-2 rounded-t-xl border border-b-0 border-slate-800 flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center flex-wrap gap-1.5">
                                    <span class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider mr-1">Insert Tag:</span>
                                    <template x-for="v in currentVariables" :key="v">
                                        <button type="button" @click.prevent="insertVariable(v, 'body', index)"
                                            class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono bg-slate-900 hover:bg-indigo-600 border border-slate-750 hover:border-indigo-500 text-indigo-300 hover:text-white transition shadow-sm group"
                                            :title="'Click to insert {{ ' + v + ' }} at cursor'">
                                            <span class="text-slate-500 group-hover:text-white">&#123;&#123;</span>
                                            <span x-text="v"></span>
                                            <span class="text-slate-500 group-hover:text-white">&#125;&#125;</span>
                                        </button>
                                    </template>
                                </div>
                                <span x-show="showVariableToast" x-cloak class="text-emerald-400 font-mono text-[10px] font-semibold animate-pulse">
                                    ✓ Inserted &#123;&#123; <span x-text="showVariableToast"></span> &#125;&#125;
                                </span>
                            </div>

                            <textarea :id="'step_body_' + index" :name="'steps[' + index + '][body]'" x-model="step.body" rows="6" :required="campaignMode === 'standard'" :disabled="campaignMode !== 'standard'" placeholder="{Hi|Hello|Hey} @{{ first_name | there }},&#10;&#10;I came across @{{ company | your company }} and wanted to connect...&#10;&#10;Best regards,&#10;Your Name"
                                class="w-full bg-slate-950 border border-slate-800 rounded-b-xl rounded-t-none p-3.5 text-xs sm:text-sm text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono leading-relaxed transition"></textarea>
                        </div>
                    </div>
                </template>

                <!-- Add Step Button -->
                <div class="flex justify-center">
                    <button type="button" @click="addStep()" class="inline-flex items-center space-x-2 bg-slate-900 hover:bg-slate-850 text-indigo-400 border border-dashed border-indigo-500/40 px-5 py-2.5 rounded-xl text-xs font-semibold transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Add Follow-up Step (Step <span x-text="steps.length + 1"></span>)</span>
                    </button>
                </div>
            </div>

            <!-- Section 3 (AI Mode): AI Automated Outreach Flow & Follow-up Timeline -->
            <div x-show="campaignMode === 'ai_personalized'" x-cloak class="space-y-4">
                <div class="bg-gradient-to-r from-violet-950/40 via-slate-900 to-indigo-950/40 p-5 sm:p-6 rounded-2xl border border-violet-500/30 space-y-4 shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-violet-500/20 pb-3">
                        <div class="flex items-center space-x-2.5">
                            <span class="w-6 h-6 rounded-lg bg-violet-600 text-white flex items-center justify-center text-xs font-bold font-mono">3</span>
                            <div>
                                <h3 class="text-sm font-bold text-white tracking-tight">AI Outreach Sequence & Follow-up Timeline</h3>
                                <p class="text-xs text-slate-400">AI generates 100% custom emails for each step. No manual templates or variables needed.</p>
                            </div>
                        </div>
                        <span class="text-[11px] font-mono px-2.5 py-1 rounded-full bg-violet-500/20 text-violet-300 border border-violet-500/30 font-semibold">
                            🤖 Zero Templates Required
                        </span>
                    </div>

                    <!-- Step 1: Initial 1-to-1 AI Cold Pitch Card -->
                    <div class="bg-slate-950/80 p-5 rounded-xl border border-violet-500/30 space-y-2.5 relative">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-2.5">
                                <span class="w-6 h-6 rounded-lg bg-violet-600 text-white flex items-center justify-center text-xs font-bold font-mono">1</span>
                                <h4 class="text-xs sm:text-sm font-bold text-white">Step 1 &bull; Initial 1-to-1 AI Cold Pitch</h4>
                            </div>
                            <span class="text-[10px] font-mono font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 px-2 py-0.5 rounded-full">
                                Instant Send (Day 0)
                            </span>
                        </div>
                        <p class="text-xs text-slate-400 leading-relaxed">
                            For every lead in your list, AI automatically crawls their website (load speed, meta tags, mobile viewport), discovers their top local competitor, and writes a respectful, consultative cold email (&lt;85 words) ending with a low-friction question.
                        </p>
                        <!-- Hidden inputs for Step 1 in AI mode -->
                        <input type="hidden" name="steps[0][delay_days]" value="0" :disabled="campaignMode !== 'ai_personalized'">
                        <input type="hidden" name="steps[0][subject]" value="" :disabled="campaignMode !== 'ai_personalized'">
                        <input type="hidden" name="steps[0][body]" value="" :disabled="campaignMode !== 'ai_personalized'">
                    </div>

                    <!-- AI Automated Follow-up Steps Timeline -->
                    <div class="space-y-3 pt-1">
                        <template x-for="(aiStep, aiIdx) in aiFollowUps" :key="aiIdx">
                            <div class="bg-slate-950/80 p-5 rounded-xl border border-slate-800 space-y-3 relative">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center space-x-2.5">
                                        <span class="w-6 h-6 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-xs font-bold font-mono" x-text="aiIdx + 2"></span>
                                        <h4 class="text-xs sm:text-sm font-bold text-white" x-text="'Step ' + (aiIdx + 2) + ' • AI Automated Follow-up #' + (aiIdx + 1)"></h4>
                                    </div>
                                    <button type="button" @click="removeAiFollowUp(aiIdx)" class="text-rose-400 hover:text-rose-300 text-xs px-2 py-1 rounded-lg hover:bg-rose-950/30 transition">
                                        Remove Follow-up
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center bg-slate-900/60 p-3 rounded-lg border border-slate-850">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-300 mb-1">Wait Delay</label>
                                        <div class="flex items-center space-x-1.5">
                                            <input type="number" x-model="aiStep.delay_days" min="1" max="60"
                                                class="w-20 bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1 text-xs text-white font-mono">
                                            <span class="text-xs text-slate-400">days after previous email</span>
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2 text-xs text-slate-400 leading-relaxed">
                                        Replies directly in the <strong>same email thread</strong> with a gentle, ultra-short (&lt;45 word) consultative bump referencing the video breakdown or technical checklist.
                                    </div>
                                </div>

                                <!-- Hidden inputs for Follow-up in AI mode -->
                                <input type="hidden" :name="'steps[' + (aiIdx + 1) + '][delay_days]'" :value="aiStep.delay_days" :disabled="campaignMode !== 'ai_personalized'">
                                <input type="hidden" :name="'steps[' + (aiIdx + 1) + '][subject]'" value="" :disabled="campaignMode !== 'ai_personalized'">
                                <input type="hidden" :name="'steps[' + (aiIdx + 1) + '][body]'" value="" :disabled="campaignMode !== 'ai_personalized'">
                            </div>
                        </template>
                    </div>

                    <!-- Add AI Follow-up Button -->
                    <div class="flex justify-center pt-2">
                        <button type="button" @click="addAiFollowUp()" class="inline-flex items-center space-x-2 bg-slate-900 hover:bg-slate-850 text-violet-400 border border-dashed border-violet-500/40 px-5 py-2.5 rounded-xl text-xs font-semibold transition">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Add AI Follow-up Step (Step <span x-text="aiFollowUps.length + 2"></span>)</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Submit Section -->
            <div class="flex items-center justify-end space-x-3 pt-3">
                <a href="{{ route('campaigns.index') }}" class="px-5 py-2.5 rounded-xl border border-slate-800 hover:border-slate-700 text-xs font-medium text-slate-400 hover:text-white transition">Cancel</a>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-6 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                    Save & Create Campaign
                </button>
            </div>
        </form>
    @endif

    <!-- Send Test Email Modal (Alpine.js) -->
    <div x-show="testModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="testModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-lg w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">Send Live Test Email</h3>
                <p class="text-xs text-slate-400 mt-0.5">Test Spintax, variable replacement, signature, and formatting in your actual inbox.</p>
            </div>

            <form action="{{ route('campaigns.test-send') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Sender Mailbox</label>
                    <select name="mailbox_id" x-model="testMailboxId" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                        @foreach($mailboxes as $m)
                            <option value="{{ $m->id }}">{{ $m->email_address }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Deliver Test To (Your Email)</label>
                    <input type="email" name="recipient_email" x-model="testRecipient" required placeholder="you@agency.com"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white">
                </div>

                <input type="hidden" name="subject" :value="testSubject">
                <input type="hidden" name="body" :value="testBody">

                <div class="p-3 bg-slate-950 rounded-xl border border-slate-850 text-xs text-slate-400 space-y-1">
                    <div><span class="text-slate-500 font-mono">Subject:</span> <span class="text-white" x-text="testSubject || '(Empty subject)'"></span></div>
                    <div class="line-clamp-2"><span class="text-slate-500 font-mono">Body:</span> <span class="text-slate-300" x-text="testBody || '(Empty body)'"></span></div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="button" @click="testModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Close</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                        Dispatch Test Email Now
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Gemini AI Copywriter Modal -->
    <div x-show="aiModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="aiModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-lg w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">✨ Write Cold Email with AI Engine</h3>
                <p class="text-xs text-slate-400 mt-0.5">Generates natural copy with Spintax and your lead list variables.</p>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">What are you offering?</label>
                    <input type="text" x-model="aiOffer" placeholder="e.g. Custom high-converting website redesign + local SEO"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Who is your target audience?</label>
                    <input type="text" x-model="aiAudience" placeholder="e.g. Dental clinic owners in Texas"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white">
                </div>
            </div>
            <div class="flex items-center justify-between pt-2">
                <button type="button" @click="aiModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                <button type="button" @click="runAiWriter()" :disabled="aiLoading" class="bg-violet-600 hover:bg-violet-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition shadow-lg">
                    <span x-text="aiLoading ? 'Generating...' : '✨ Generate & Insert'"></span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection
