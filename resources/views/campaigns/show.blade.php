@extends('layouts.app')

@section('content')
<div class="space-y-7" x-data="{
    enrollModalOpen: false,
    testModalOpen: false,
    testMailboxId: '{{ $campaign->mailboxes->first()?->id }}',
    testRecipient: '',
    testSubject: '',
    testBody: '',
    openTestModal(subject, body) {
        this.testSubject = subject;
        this.testBody = body;
        this.testModalOpen = true;
    },
    draftModalOpen: false,
    regenerating: false,
    selectedDraft: {
        id: null,
        leadEmail: '',
        leadCompany: '',
        website: '',
        auditSummary: '',
        competitorName: '',
        competitorReviews: '',
        subject: '',
        body: '',
        status: '',
        validationPassed: true,
        validationNotes: ''
    },
    aiLive: {
        totalRecipients: {{ $campaign->recipients()->count() }},
        totalGenerated: {{ $aiStats['total_drafts'] }},
        approved: {{ $aiStats['approved'] }},
        pendingReview: {{ $aiStats['pending_review'] }},
        needsReview: {{ $aiStats['needs_review'] }},
        isProcessing: false,
        percent: {{ $campaign->recipients()->count() > 0 ? round(($aiStats['total_drafts'] / $campaign->recipients()->count()) * 100, 1) : 0 }}
    },
    pollingTimer: null,
    init() {
        this.checkAiStatus();
        this.startPolling();
    },
    async checkAiStatus() {
        try {
            const res = await fetch('{{ route('campaigns.ai.status', $campaign) }}');
            if (!res.ok) return;
            const data = await res.json();
            const prevTotal = this.aiLive.totalGenerated;
            this.aiLive.totalRecipients = data.total_recipients;
            this.aiLive.totalGenerated = data.total_generated;
            this.aiLive.approved = data.approved;
            this.aiLive.pendingReview = data.pending_review;
            this.aiLive.needsReview = data.needs_review;
            this.aiLive.isProcessing = data.is_processing;
            this.aiLive.percent = data.percent;

            if (data.is_processing) {
                this.startPolling();
            } else if (!data.is_processing && prevTotal > 0 && data.total_generated > prevTotal) {
                window.location.reload();
            }
        } catch (e) {
            console.error('Error checking AI status:', e);
        }
    },
    startPolling() {
        if (this.pollingTimer) return;
        this.pollingTimer = setInterval(() => {
            this.checkAiStatus();
        }, 3000);
    },
    stopPolling() {
        if (this.pollingTimer) {
            clearInterval(this.pollingTimer);
            this.pollingTimer = null;
        }
    },
    async triggerGenerate(limit, isSync = false) {
        this.aiLive.isProcessing = true;
        this.startPolling();
        try {
            const csrf = '{{ csrf_token() }}';
            const res = await fetch('{{ route('campaigns.ai.generate', $campaign) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ limit: limit, sync: isSync ? 1 : 0 })
            });
            const data = await res.json();
            await this.checkAiStatus();
            if (isSync) {
                window.location.reload();
            }
        } catch (e) {
            console.error('Error triggering generate:', e);
            this.aiLive.isProcessing = false;
        }
    },
    async regenerateDraftInModal() {
        if (!this.selectedDraft.id) return;
        this.regenerating = true;
        try {
            const csrf = '{{ csrf_token() }}';
            const res = await fetch('/ai-personalization/drafts/' + this.selectedDraft.id + '/regenerate', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                }
            });
            const data = await res.json();
            if (data.success && data.draft) {
                this.selectedDraft.subject = data.draft.subject;
                this.selectedDraft.body = data.draft.body;
                this.selectedDraft.status = data.draft.status;
                this.selectedDraft.validationPassed = data.draft.validationPassed;
                this.selectedDraft.validationNotes = data.draft.validationNotes;
                alert('Draft regenerated successfully with Active AI model!');
                window.location.reload();
            } else {
                alert('Failed to regenerate: ' + (data.error || 'Unknown error'));
            }
        } catch (e) {
            alert('Error contacting server to regenerate draft.');
        } finally {
            this.regenerating = false;
        }
    },
    isRegeneratingFlagged: false,
    async triggerRegenerateFlagged(limit = 500, isSync = false) {
        if (this.isRegeneratingFlagged) return;
        this.isRegeneratingFlagged = true;
        this.aiLive.isProcessing = true;
        this.startPolling();
        try {
            const csrf = '{{ csrf_token() }}';
            const res = await fetch('{{ route('campaigns.ai.regenerate-flagged', $campaign) }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ limit: limit, sync: isSync ? 1 : 0 })
            });
            const data = await res.json();
            if (data.success) {
                await this.checkAiStatus();
                if (isSync) {
                    window.location.reload();
                }
            } else {
                alert('Regeneration error: ' + (data.message || 'Unknown error'));
            }
        } catch (e) {
            console.error('Error regenerating flagged drafts:', e);
            alert('Failed to regenerate flagged drafts.');
        } finally {
            this.isRegeneratingFlagged = false;
        }
    },
    openDraftModal(draft) {
        this.selectedDraft = draft;
        this.draftModalOpen = true;
    },
    async saveDraft(autoApprove = false) {
        if (!this.selectedDraft.id) return;
        try {
            const res = await fetch('/ai-personalization/drafts/' + this.selectedDraft.id, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    subject: this.selectedDraft.subject,
                    body: this.selectedDraft.body,
                    auto_approve: autoApprove ? 1 : 0
                })
            });
            const data = await res.json();
            if (data.success) {
                alert(autoApprove ? 'Draft approved successfully!' : 'Draft saved!');
                window.location.reload();
            } else {
                alert('Failed to save draft.');
            }
        } catch (e) {
            alert('Error updating draft.');
        }
    },
    async rejectSelectedDraft() {
        if (!this.selectedDraft.id) return;
        try {
            const res = await fetch('/ai-personalization/drafts/' + this.selectedDraft.id + '/reject', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            });
            const data = await res.json();
            if (data.success) {
                alert('Draft rejected.');
                window.location.reload();
            }
        } catch (e) {
            alert('Error rejecting draft.');
        }
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm">
        <div>
            <div class="flex items-center space-x-3">
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">{{ $campaign->name }}</h1>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold {{ $campaign->status === 'running' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">
                    @if($campaign->status === 'running')
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    @endif
                    {{ ucfirst($campaign->status) }}
                </span>
            </div>
            <p class="text-slate-400 text-xs mt-1">
                Timezone: <span class="text-slate-300 font-mono">{{ $campaign->timezone }}</span> &bull;
                Schedule: <span class="text-indigo-400 font-mono">{{ substr($campaign->sending_window_start ?? '09:00:00', 0, 5) }} - {{ substr($campaign->sending_window_end ?? '18:00:00', 0, 5) }}</span> &bull;
                Created {{ $campaign->created_at->diffForHumans() }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
            <button type="button" @click="enrollModalOpen = true" class="bg-indigo-600/10 hover:bg-indigo-600 border border-indigo-500/30 text-indigo-400 hover:text-white font-semibold px-3.5 py-2 rounded-xl text-xs transition flex items-center space-x-1.5">
                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                </svg>
                <span>+ Enroll Leads</span>
            </button>

            <form action="{{ route('campaigns.toggle', $campaign) }}" method="POST">
                @csrf
                <button type="submit" class="font-semibold px-4 py-2 rounded-xl text-xs transition {{ $campaign->status === 'running' ? 'bg-amber-600 hover:bg-amber-500 text-white' : 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-600/30' }}">
                    {{ $campaign->status === 'running' ? 'Pause Campaign' : 'Launch / Resume' }}
                </button>
            </form>

            <a href="{{ route('campaigns.edit', $campaign) }}" class="px-3.5 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs text-slate-300 hover:text-white hover:border-slate-700 transition font-medium">Edit</a>

            <form action="{{ route('campaigns.duplicate', $campaign) }}" method="POST">
                @csrf
                <button type="submit" class="px-3.5 py-2 rounded-xl border border-slate-800 bg-slate-900 text-xs text-indigo-400 hover:text-white hover:border-indigo-500/40 transition font-medium">Duplicate</button>
            </form>

            <form action="{{ route('campaigns.destroy', $campaign) }}" method="POST" onsubmit="return confirm('⚠️ Are you sure you want to permanently delete this campaign: \'{{ addslashes($campaign->name) }}\'?\n\nThis will permanently delete:\n• All enrolled leads and sending queue\n• All generated AI personalization drafts\n• Analytics, open rates & sending history\n\nThis action cannot be undone!')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3.5 py-2 rounded-xl border border-rose-500/30 bg-rose-500/10 text-xs text-rose-400 hover:bg-rose-600 hover:text-white transition font-medium">Delete</button>
            </form>
        </div>
    </div>

    <!-- Mailbox Pool & Sequence Steps Grid -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Sender Mailbox Pool -->
        <div class="bg-slate-900/60 p-5 sm:p-6 rounded-2xl border border-slate-800/80 shadow-sm flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-bold text-white mb-2.5 flex items-center justify-between">
                    <span>Sender Mailbox Pool</span>
                    <span class="text-xs px-2 py-0.5 rounded bg-slate-800 text-indigo-400 font-mono">{{ $campaign->mailboxes->count() }} accounts</span>
                </h2>
                <div class="space-y-2 max-h-48 overflow-y-auto">
                    @foreach($campaign->mailboxes as $m)
                        <div class="text-xs bg-slate-950/60 p-2.5 rounded-xl border border-slate-850 flex items-center justify-between">
                            <span class="truncate text-slate-200 font-medium">{{ $m->email_address }}</span>
                            <span class="text-[10px] text-indigo-400 font-mono shrink-0 ml-2">{{ $m->effective_daily_limit }}/day</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Schedule info box -->
            <div class="mt-4 pt-3.5 border-t border-slate-850 text-xs text-slate-400 space-y-1">
                <div class="flex justify-between">
                    <span class="text-slate-500">Sending Hours:</span>
                    <span class="font-mono text-slate-300">{{ substr($campaign->sending_window_start ?? '09:00:00', 0, 5) }} - {{ substr($campaign->sending_window_end ?? '18:00:00', 0, 5) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Current In-Window:</span>
                    <span class="font-semibold {{ $campaign->isWithinSendingWindow() ? 'text-emerald-400' : 'text-amber-400' }}">
                        {{ $campaign->isWithinSendingWindow() ? 'Active Now' : 'Outside Window (Sleeping)' }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Sequence Steps Timeline -->
        <div class="md:col-span-2 bg-slate-900/60 p-5 sm:p-6 rounded-2xl border border-slate-800/80 shadow-sm">
            @if(!empty($abStats))
                <div class="mb-4 pb-4 border-b border-slate-800/80">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-indigo-400 mb-2">A/B Subject Test Performance</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($abStats as $variant => $st)
                            <div class="p-3 rounded-xl bg-slate-950 border border-slate-850 flex items-center justify-between">
                                <div>
                                    <span class="text-xs font-bold text-white">Variant {{ $variant }}</span>
                                    <div class="text-[11px] text-slate-400">{{ $st['sent'] }} sent &bull; {{ $st['replied'] }} replied</div>
                                </div>
                                <span class="text-base font-extrabold text-emerald-400 font-mono">{{ $st['rate'] }}%</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <h2 class="text-sm font-bold text-white mb-3 flex items-center justify-between">
                <span>Sequence Steps Timeline ({{ $campaign->steps->count() }} steps)</span>
                <span class="text-[11px] text-slate-400 font-mono">Auto Stop-on-Reply</span>
            </h2>
            <div class="space-y-3">
                @foreach($campaign->steps as $step)
                    <div class="bg-slate-950/60 p-4 rounded-xl border border-slate-850 hover:border-slate-800 transition">
                        <div class="flex items-center justify-between text-xs mb-1.5">
                            <span class="font-bold text-indigo-400 font-mono">Step {{ $step->step_number }}: {{ $step->subject_template }}</span>
                            <div class="flex items-center space-x-2">
                                <span class="text-slate-500 font-mono text-[11px]">{{ $step->step_number == 1 ? 'Sent Immediately' : "Wait {$step->delay_days} days" }}</span>
                                <button type="button" @click="openTestModal(@js($step->subject_template ?? ''), @js($step->body_template))"
                                    class="text-[11px] text-slate-400 hover:text-indigo-300 transition underline">
                                    Test Send
                                </button>
                            </div>
                        </div>
                        <p class="text-xs text-slate-400 font-mono line-clamp-2 leading-relaxed">{{ $step->body_template }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @if($campaign->is_ai_personalized)
        <!-- 1-to-1 AI Personalization Studio Card (Dynamic Live Telemetry) -->
        <div class="bg-gradient-to-br from-indigo-950/60 via-slate-900 to-slate-900 p-5 sm:p-6 rounded-2xl border border-indigo-500/30 shadow-xl space-y-5">
            <!-- Studio Header: Title & Action Toolbar -->
            <div class="flex flex-col xl:flex-row items-start xl:items-center justify-between gap-4">
                <!-- Left: Studio Title & Info -->
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="w-8 h-8 rounded-xl bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-sm font-bold shadow-inner">⚡</span>
                        <h2 class="text-base font-bold text-white tracking-tight">1-to-1 AI Personalization & Audit Studio</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400" :class="aiLive.isProcessing ? 'animate-ping' : ''"></span>
                            <span x-text="aiLive.isProcessing ? 'AI Engine Processing...' : 'Multi-Model AI Active'"></span>
                        </span>
                    </div>
                    <p class="text-xs text-slate-400 mt-1 max-w-2xl leading-relaxed">
                        Combines <strong class="text-slate-300">Website Auto-Audit</strong> and <strong class="text-slate-300">Google Local Competitors</strong> to draft 100% unique cold emails using <span class="text-indigo-400 font-medium">Groq / Multi-Model AI</span>.
                    </p>
                </div>

                <!-- Right: Action Buttons Toolbar -->
                <div class="flex flex-wrap items-center gap-2.5 w-full xl:w-auto xl:justify-end">
                    <!-- Background Processing Indicator Button -->
                    <button x-show="aiLive.isProcessing" type="button" disabled
                        class="bg-indigo-600/30 text-indigo-300 border border-indigo-500/50 font-semibold px-4 py-2 rounded-xl text-xs flex items-center space-x-2 cursor-wait shadow-sm">
                        <svg class="animate-spin w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>Generating Live in Background...</span>
                    </button>

                    <!-- Instant 10 Live (Always Available) -->
                    <button type="button" @click="triggerGenerate(10, true)"
                        class="bg-slate-800/80 hover:bg-slate-750 text-indigo-300 hover:text-white border border-slate-700 font-semibold px-3.5 py-2 rounded-xl text-xs transition duration-150 flex items-center space-x-1.5 shadow-sm"
                        title="Audits and generates copy for next 10 leads live">
                        <span>⚡ Generate Next 10 Live</span>
                    </button>

                    <!-- Pre-Generate All (Hidden when already processing) -->
                    <button x-show="!aiLive.isProcessing" type="button" @click="triggerGenerate(500, false)"
                        class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center space-x-1.5"
                        title="Processes all queued leads in the background with live progress tracking">
                        <span>✨ Pre-Generate All in Background</span>
                    </button>

                    <!-- 1-Click Approve All (Shown whenever ready drafts exist) -->
                    <div x-show="aiLive.pendingReview > 0">
                        <form action="{{ route('campaigns.ai.approve-all', $campaign) }}" method="POST">
                            @csrf
                            <button type="submit" class="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-emerald-600/30 flex items-center space-x-1.5">
                                <span>✅ 1-Click Approve All (<span x-text="aiLive.pendingReview"></span>)</span>
                            </button>
                        </form>
                    </div>

                    <!-- Re-Generate Flagged Toolbar (Shown whenever flagged drafts exist) -->
                    <div x-show="aiLive.needsReview > 0" class="flex items-center gap-1.5">
                        <button type="button" @click="triggerRegenerateFlagged(500, false)" :disabled="isRegeneratingFlagged"
                            class="bg-amber-600 hover:bg-amber-500 disabled:opacity-50 text-white font-semibold px-3 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-amber-600/30 flex items-center space-x-1.5"
                            title="Dispatches background worker to re-generate all flagged drafts with active AI (Groq)">
                            <span x-show="!isRegeneratingFlagged">🔄 Re-Gen Flagged (<span x-text="aiLive.needsReview"></span>)</span>
                            <span x-show="isRegeneratingFlagged" class="flex items-center gap-1.5">
                                <svg class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Re-generating...</span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Studio Telemetry & Progress Panel -->
            <div class="border-t border-indigo-500/15 pt-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <!-- Dynamic Status Pills -->
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <a href="{{ route('campaigns.show', [$campaign, 'status' => 'drafts']) }}" class="px-2.5 py-1.5 rounded-lg bg-slate-950/80 hover:bg-slate-800 border border-slate-800 text-slate-300 transition flex items-center gap-1.5 shadow-sm">
                            <span class="text-slate-400">Total Generated:</span> <strong class="text-white font-mono" x-text="aiLive.totalGenerated"></strong>
                        </a>
                        <a href="{{ route('campaigns.show', [$campaign, 'status' => 'approved']) }}" class="px-2.5 py-1.5 rounded-lg bg-emerald-950/40 hover:bg-emerald-900/50 border border-emerald-500/30 text-emerald-300 transition flex items-center gap-1.5 shadow-sm">
                            <span>✓ Approved to Send:</span> <strong class="text-emerald-400 font-mono" x-text="aiLive.approved"></strong>
                        </a>
                        <a href="{{ route('campaigns.show', [$campaign, 'status' => 'pending_review']) }}" class="px-2.5 py-1.5 rounded-lg bg-indigo-950/40 hover:bg-indigo-900/50 border border-indigo-500/30 text-indigo-300 transition flex items-center gap-1.5 shadow-sm">
                            <span>⏳ Ready for Approval:</span> <strong class="text-indigo-400 font-mono" x-text="aiLive.pendingReview"></strong>
                        </a>
                        <a x-show="aiLive.needsReview > 0" href="{{ route('campaigns.show', [$campaign, 'status' => 'needs_review']) }}" class="px-2.5 py-1.5 rounded-lg bg-amber-950/40 hover:bg-amber-900/50 border border-amber-500/30 text-amber-300 transition flex items-center gap-1.5 shadow-sm">
                            <span>⚠️ Needs Review:</span> <strong class="text-amber-400 font-mono" x-text="aiLive.needsReview"></strong>
                        </a>
                    </div>

                    <!-- Progress Percentage Counter -->
                    <div class="text-right text-xs font-mono">
                        <span class="text-slate-400">Personalization Progress:</span>
                        <strong class="text-indigo-300 font-bold ml-1" x-text="aiLive.totalGenerated + ' / ' + aiLive.totalRecipients + ' leads (' + aiLive.percent + '%)'"></strong>
                    </div>
                </div>

                <!-- Animated Live Progress Bar -->
                <div x-show="aiLive.isProcessing || aiLive.totalGenerated > 0" class="mt-3 space-y-1">
                    <div class="w-full bg-slate-950/90 rounded-full h-2.5 overflow-hidden border border-slate-800/80 shadow-inner">
                        <div class="bg-gradient-to-r from-indigo-500 via-purple-500 to-emerald-400 h-2.5 transition-all duration-500 rounded-full"
                             :style="'width: ' + Math.min(100, aiLive.percent) + '%'"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] pt-0.5">
                        <span class="text-slate-400 flex items-center gap-1.5">
                            <span x-show="aiLive.isProcessing" class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            <span x-show="aiLive.isProcessing" class="text-emerald-400 font-semibold">Active AI Engine is Auditing & Writing Copies in Background...</span>
                            <span x-show="!aiLive.isProcessing && aiLive.totalGenerated > 0" class="text-slate-400">Personalization batch complete.</span>
                        </span>
                        <span class="text-slate-500 text-[10px]">Auto-updates live every 3s</span>
                    </div>
                </div>
            </div>
        </div>
    @else
        <!-- Standard Template Outreach Mode Badge -->
        <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 flex items-center justify-between text-xs text-slate-400">
            <div class="flex items-center space-x-2.5">
                <span class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-sm font-bold">📄</span>
                <div>
                    <span class="font-bold text-white block">Standard Template Outreach Mode</span>
                    <span class="text-slate-400 text-[11px]">Leads receive your pre-configured step templates and follow-ups with variable tags.</span>
                </div>
            </div>
            <a href="{{ route('campaigns.edit', $campaign) }}" class="text-indigo-400 hover:text-indigo-300 font-semibold px-3 py-1.5 rounded-lg border border-slate-800 bg-slate-900 transition">
                Switch Mode &rarr;
            </a>
        </div>
    @endif

    <!-- Enrolled Leads Table with Status Filters -->
    <div class="bg-slate-900/60 rounded-2xl border border-slate-800/80 overflow-hidden shadow-sm">
        <div class="p-5 sm:p-6 border-b border-slate-800/80 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h2 class="font-bold text-white text-base tracking-tight">Leads & Telemetry ({{ $counts['all'] }})</h2>
                <p class="text-xs text-slate-400 mt-0.5">Filter by progress status to track contacted vs unused waiting leads.</p>
            </div>

            <!-- Status Filter Tabs -->
            <div class="flex items-center space-x-1.5 bg-slate-950 p-1 rounded-xl border border-slate-850 overflow-x-auto max-w-full">
                <a href="{{ route('campaigns.show', [$campaign, 'status' => 'all']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ $statusFilter === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    All ({{ $counts['all'] }})
                </a>
                @if($campaign->is_ai_personalized)
                    <a href="{{ route('campaigns.show', [$campaign, 'status' => 'drafts']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ in_array($statusFilter, ['drafts', 'pending_review', 'approved', 'needs_review']) ? 'bg-indigo-600 text-white shadow-sm' : 'text-indigo-400 hover:text-white' }}">
                        ✨ AI Drafts ({{ $aiStats['total_drafts'] }})
                    </a>
                @endif
                <a href="{{ route('campaigns.show', [$campaign, 'status' => 'queued']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ $statusFilter === 'queued' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Waiting / Unused ({{ $counts['queued'] }})
                </a>
                <a href="{{ route('campaigns.show', [$campaign, 'status' => 'in_progress']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ $statusFilter === 'in_progress' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Contacted ({{ $counts['in_progress'] }})
                </a>
                <a href="{{ route('campaigns.show', [$campaign, 'status' => 'replied']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ $statusFilter === 'replied' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Replied ({{ $counts['replied'] }})
                </a>
                <a href="{{ route('campaigns.show', [$campaign, 'status' => 'completed']) }}" class="px-2.5 py-1 rounded-lg text-xs font-semibold whitespace-nowrap transition {{ $statusFilter === 'completed' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Completed ({{ $counts['completed'] }})
                </a>
            </div>
        </div>

        @if($recipients->isEmpty())
            <div class="p-10 text-center text-slate-400 text-xs">
                No leads found in "{{ ucfirst($statusFilter) }}" status.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-950/60 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-800/80">
                        <tr>
                            <th class="px-6 py-3.5">Lead Email</th>
                            <th class="px-6 py-3.5">Locked Sender Mailbox</th>
                            <th class="px-6 py-3.5">AI Personalization</th>
                            <th class="px-6 py-3.5">Progression</th>
                            <th class="px-6 py-3.5">Current Status</th>
                            <th class="px-6 py-3.5">Next Due</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 text-xs">
                        @foreach($recipients as $recipient)
                            <tr class="hover:bg-slate-850/50 transition duration-150">
                                <td class="px-6 py-4 font-medium text-white">
                                    @if($recipient->contact->hasRealEmail())
                                        <div>{{ $recipient->contact->email }}</div>
                                        @if($recipient->contact->company)
                                            <div class="text-[11px] text-slate-400 font-normal">{{ $recipient->contact->company }}</div>
                                        @endif
                                    @else
                                        <div>{{ $recipient->contact->company ?: ($recipient->contact->full_name ?: 'Phone-Only Lead') }}</div>
                                        <div class="mt-0.5 flex items-center gap-1.5 text-[11px] font-normal">
                                            <span class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-300 border border-amber-500/30 text-[10px]">📞 {{ $recipient->contact->display_phone ?: 'Phone Lead' }}</span>
                                            <span class="text-slate-500 text-[10px]">No Real Email</span>
                                        </div>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-400 font-mono text-[11px]">
                                    @if($recipient->mailbox)
                                        <span class="text-indigo-400">{{ $recipient->mailbox->email_address }}</span>
                                    @else
                                        <span class="text-slate-600">Locked on Step 1 dispatch</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    @php
                                        $draft = $recipient->currentStepDraft();
                                        $audit = $recipient->contact->latestWebsiteAudit;
                                        $comp = $recipient->contact->latestCompetitorAnalysis;
                                    @endphp
                                    @if($draft)
                                        @php
                                            $draftPayload = [
                                                'id' => $draft->id,
                                                'leadEmail' => $recipient->contact->email,
                                                'leadCompany' => $recipient->contact->company ?? '',
                                                'website' => $recipient->contact->website ?? '',
                                                'auditSummary' => $audit?->audit_summary ?? 'No audit run yet',
                                                'competitorName' => $comp?->competitor_name ?? 'No competitor benchmark',
                                                'competitorReviews' => $comp?->rating ? $comp->rating . '★ (' . $comp->review_count . ' reviews)' : '',
                                                'subject' => $draft->subject,
                                                'body' => $draft->body,
                                                'status' => $draft->review_status,
                                                'validationPassed' => (bool) $draft->validation_passed,
                                                'validationNotes' => $draft->validation_notes ?? '',
                                            ];
                                        @endphp
                                        <div class="flex items-center space-x-2">
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold
                                                {{ $draft->review_status === 'approved' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' :
                                                   ($draft->review_status === 'pending_review' ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' : 'bg-amber-500/10 text-amber-400 border border-amber-500/20') }}">
                                                {{ $draft->review_status === 'approved' ? '✓ Approved' : ($draft->review_status === 'pending_review' ? '⏳ Ready' : '⚠️ Flagged') }}
                                            </span>
                                            <button type="button" @click="openDraftModal(@js($draftPayload))" class="text-indigo-400 hover:text-white transition text-xs font-semibold underline">
                                                View/Edit
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-slate-500 text-[11px]">Template</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-slate-300 font-mono">Step {{ $recipient->current_step_number }}</td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold
                                        {{ $recipient->status === 'replied' ? 'bg-sky-500/10 text-sky-400 border border-sky-500/20' :
                                           ($recipient->status === 'in_progress' ? 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' :
                                           ($recipient->status === 'completed' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-300 border border-slate-700')) }}">
                                        {{ ucfirst($recipient->status) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-400 font-mono text-[11px]">
                                    {{ $recipient->next_step_due_at ? $recipient->next_step_due_at->diffForHumans() : '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-800/80">
                {{ $recipients->links() }}
            </div>
        @endif
    </div>

    <!-- Enroll Leads Modal (Alpine.js) -->
    <div x-show="enrollModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="enrollModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">Enroll More Leads into Campaign</h3>
                <p class="text-xs text-slate-400 mt-0.5">Select a contact list to add prospects to this active sequence.</p>
            </div>

            <form action="{{ route('campaigns.enroll', $campaign) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Select Audience List</label>
                    <select name="contact_list_id" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                        <option value="">-- Choose List --</option>
                        @foreach($contactLists as $list)
                            <option value="{{ $list->id }}">{{ $list->name }} ({{ $list->contacts_count }} leads)</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="button" @click="enrollModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                        Enroll Prospects Now
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Live Test Email Modal (Alpine.js) -->
    <div x-show="testModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="testModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-lg w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">Send Live Test Email</h3>
                <p class="text-xs text-slate-400 mt-0.5">Verify Spintax, variable replacement, signature, and formatting in your actual inbox.</p>
            </div>

            <form action="{{ route('campaigns.test-send') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Sender Mailbox</label>
                    <select name="mailbox_id" x-model="testMailboxId" required class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                        @foreach($campaign->mailboxes as $m)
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

    <!-- 1-to-1 AI Draft Review & Edit Modal (Alpine.js) -->
    <div x-show="draftModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/85 backdrop-blur-sm">
        <div @click.away="draftModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-2xl w-full shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-start justify-between border-b border-slate-800/80 pb-3">
                <div>
                    <div class="flex items-center space-x-2">
                        <span class="w-6 h-6 rounded-lg bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-xs font-bold">✨</span>
                        <h3 class="text-base font-bold text-white tracking-tight">1-to-1 AI Personalized Email Draft</h3>
                    </div>
                    <p class="text-xs text-slate-400 mt-1">
                        Prospect: <strong class="text-white" x-text="selectedDraft.leadEmail"></strong> &bull;
                        Company: <span class="text-indigo-400" x-text="selectedDraft.leadCompany || 'N/A'"></span>
                    </p>
                </div>
                <button type="button" @click="draftModalOpen = false" class="text-slate-400 hover:text-white text-lg font-bold leading-none">&times;</button>
            </div>

            <!-- Intelligence Inspector Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <!-- Website Audit Card -->
                <div class="p-3 bg-slate-950/80 rounded-xl border border-slate-850 space-y-1">
                    <span class="text-[10px] uppercase font-bold text-indigo-400 tracking-wider">Verified Website Audit</span>
                    <div class="text-slate-300 line-clamp-3 leading-relaxed" x-text="selectedDraft.auditSummary"></div>
                </div>

                <!-- Competitor Benchmark Card -->
                <div class="p-3 bg-slate-950/80 rounded-xl border border-slate-850 space-y-1">
                    <span class="text-[10px] uppercase font-bold text-purple-400 tracking-wider">Local Benchmark Competitor</span>
                    <div class="font-bold text-white" x-text="selectedDraft.competitorName"></div>
                    <div class="text-amber-400 font-mono text-[11px]" x-text="selectedDraft.competitorReviews"></div>
                </div>
            </div>

            <!-- Validation Status Banner -->
            <div class="p-2.5 rounded-xl text-xs flex items-center space-x-2"
                :class="selectedDraft.validationPassed ? 'bg-emerald-500/10 text-emerald-300 border border-emerald-500/20' : 'bg-amber-500/10 text-amber-300 border border-amber-500/20'">
                <span x-text="selectedDraft.validationPassed ? '✓' : '⚠️'"></span>
                <span class="font-mono text-[11px]" x-text="selectedDraft.validationNotes || 'Passed all integrity and word-count checks.'"></span>
            </div>

            <!-- Editable Subject & Body -->
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Subject Line</label>
                    <input type="text" x-model="selectedDraft.subject" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-semibold text-slate-300">Email Body</label>
                        <span class="text-[10px] text-slate-500 font-mono">100% Unique to Prospect</span>
                    </div>
                    <textarea rows="7" x-model="selectedDraft.body" class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white font-mono leading-relaxed focus:outline-none focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-800/80">
                <div class="flex items-center space-x-2">
                    <button type="button" @click="rejectSelectedDraft()" class="px-3.5 py-2 rounded-xl border border-rose-500/30 text-rose-400 hover:bg-rose-600 hover:text-white text-xs font-medium transition">
                        Reject Draft
                    </button>
                    <button type="button" @click="regenerateDraftInModal()" :disabled="regenerating"
                        class="px-3.5 py-2 rounded-xl border border-amber-500/30 text-amber-300 hover:bg-amber-600 hover:text-white text-xs font-medium transition flex items-center space-x-1.5"
                        title="Re-generates this draft using currently selected AI Provider and unflags it">
                        <svg class="w-3.5 h-3.5" :class="regenerating ? 'animate-spin' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span x-text="regenerating ? 'Re-Generating...' : '⚡ Re-Generate (Active AI)'"></span>
                    </button>
                </div>

                <div class="flex items-center space-x-2">
                    <button type="button" @click="saveDraft(false)" class="px-3.5 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-300 hover:text-white hover:bg-slate-800 transition">
                        Save Changes
                    </button>
                    <button type="button" @click="saveDraft(true)" class="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-emerald-600/30">
                        ✓ Approve to Send
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
