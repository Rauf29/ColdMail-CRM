@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <!-- Header & Controls -->
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/70 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm space-y-5">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="flex items-center space-x-3">
                    <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white flex items-center space-x-2">
                        <span>Unified Replies Feed</span>
                    </h1>
                    @if($unreadHumanCount > 0)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/20 text-indigo-300 border border-indigo-500/30">
                            {{ $unreadHumanCount }} unread
                        </span>
                    @endif
                </div>
                <p class="text-slate-400 text-xs sm:text-sm mt-1">
                    Live aggregated prospect responses across all connected outreach accounts.
                </p>
            </div>

            <!-- Mailbox Selector Filter -->
            <div class="flex items-center space-x-2">
                <form method="GET" action="{{ route('replies.index') }}" class="flex items-center space-x-2">
                    <input type="hidden" name="filter" value="{{ $classification }}">
                    <input type="hidden" name="status" value="{{ $readStatus }}">
                    <label for="mailbox_id" class="text-xs font-semibold text-slate-400 shrink-0">Mailbox:</label>
                    <div class="relative">
                        <select name="mailbox_id" id="mailbox_id" onchange="this.form.submit()" class="bg-slate-950 text-white text-xs font-semibold rounded-xl border border-slate-800 px-3 py-2 pr-8 focus:ring-2 focus:ring-indigo-500 focus:outline-none appearance-none cursor-pointer">
                            <option value="all" {{ $selectedMailboxId === 'all' ? 'selected' : '' }}>
                                📬 All Mailboxes (Unified)
                            </option>
                            @foreach($mailboxes as $mbox)
                                @php
                                    $mboxUnread = $mailboxUnreadMap[$mbox->id] ?? 0;
                                @endphp
                                <option value="{{ $mbox->id }}" {{ (string)$selectedMailboxId === (string)$mbox->id ? 'selected' : '' }}>
                                    {{ $mbox->email_address }} {{ $mboxUnread > 0 ? "({$mboxUnread} new)" : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Filter Sub-bar: Classification tabs & Read/Unread filters -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-slate-800/80">
            <!-- Classification Tabs -->
            <div class="flex items-center space-x-1.5 bg-slate-950 p-1 rounded-xl border border-slate-850">
                <a href="{{ route('replies.index', ['filter' => 'human_reply', 'mailbox_id' => $selectedMailboxId, 'status' => $readStatus]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $classification === 'human_reply' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Human Responses
                </a>
                <a href="{{ route('replies.index', ['filter' => 'auto_reply', 'mailbox_id' => $selectedMailboxId, 'status' => $readStatus]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $classification === 'auto_reply' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    Out of Office
                </a>
                <a href="{{ route('replies.index', ['filter' => 'all', 'mailbox_id' => $selectedMailboxId, 'status' => $readStatus]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $classification === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">
                    All Synced
                </a>
            </div>

            <!-- Read / Unread Status Filter & Mark All Read -->
            <div class="flex items-center space-x-2">
                <div class="flex items-center space-x-1 bg-slate-950 p-1 rounded-xl border border-slate-850">
                    <a href="{{ route('replies.index', ['filter' => $classification, 'mailbox_id' => $selectedMailboxId, 'status' => 'all']) }}" class="px-2.5 py-1 rounded-lg text-xs font-medium transition {{ $readStatus === 'all' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white' }}">
                        All Status
                    </a>
                    <a href="{{ route('replies.index', ['filter' => $classification, 'mailbox_id' => $selectedMailboxId, 'status' => 'unread']) }}" class="px-2.5 py-1 rounded-lg text-xs font-medium transition flex items-center space-x-1 {{ $readStatus === 'unread' ? 'bg-indigo-600/30 text-indigo-300 border border-indigo-500/30' : 'text-slate-400 hover:text-white' }}">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                        <span>Unread Only</span>
                    </a>
                    <a href="{{ route('replies.index', ['filter' => $classification, 'mailbox_id' => $selectedMailboxId, 'status' => 'read']) }}" class="px-2.5 py-1 rounded-lg text-xs font-medium transition {{ $readStatus === 'read' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white' }}">
                        Read
                    </a>
                </div>

                @if($messages->isNotEmpty())
                    <form method="POST" action="{{ route('replies.mark-all-read') }}">
                        @csrf
                        @if($selectedMailboxId !== 'all')
                            <input type="hidden" name="mailbox_id" value="{{ $selectedMailboxId }}">
                        @endif
                        <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-400 hover:text-white hover:bg-slate-800/80 border border-slate-800 transition">
                            Mark All Read
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <!-- New Replies Alert Banner (Gmail style) -->
    @if($unreadHumanCount > 0 && $readStatus !== 'unread')
        <div class="bg-gradient-to-r from-indigo-950/80 via-indigo-900/40 to-slate-900 p-4 rounded-2xl border border-indigo-500/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-lg shadow-indigo-950/20">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-500/20 text-indigo-400 border border-indigo-500/30 flex items-center justify-center shrink-0">
                    <span class="relative flex h-3 w-3">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-indigo-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-indigo-500"></span>
                    </span>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-white flex items-center space-x-2">
                        <span>New prospect responses detected</span>
                        <span class="bg-indigo-500/30 text-indigo-300 text-[10px] font-mono px-2 py-0.5 rounded-full border border-indigo-500/40">{{ $unreadHumanCount }} unread</span>
                    </h3>
                    <p class="text-xs text-indigo-200/70 mt-0.5">Prospects reply fastest when contacted promptly. Click to view unread messages.</p>
                </div>
            </div>

            <div class="flex items-center space-x-2 shrink-0">
                <a href="{{ route('replies.index', ['filter' => 'human_reply', 'mailbox_id' => $selectedMailboxId, 'status' => 'unread']) }}" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-xs px-3.5 py-1.5 rounded-xl transition shadow-sm">
                    View Unread
                </a>
            </div>
        </div>
    @endif

    @if($messages->isEmpty())
        <div class="bg-slate-900/60 p-12 rounded-2xl border border-slate-800/80 text-center">
            <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mx-auto mb-4 border border-indigo-500/20">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                </svg>
            </div>
            <h3 class="text-base font-bold text-white">No Responses Found</h3>
            <p class="text-slate-400 text-xs max-w-md mx-auto mt-1">
                @if($selectedMailboxId !== 'all' || $readStatus !== 'all')
                    No messages matched the current mailbox or status filters.
                    <a href="{{ route('replies.index') }}" class="text-indigo-400 underline ml-1">Reset all filters</a>
                @else
                    When prospects respond to your cold emails, replies will instantly populate here along with a 1-click button to reply directly on Gmail Web.
                @endif
            </p>
        </div>
    @else
        <div class="space-y-3.5">
            @foreach($messages as $msg)
                @php
                    $isUnread = !$msg->is_read;
                @endphp
                <div class="p-5 sm:p-6 rounded-2xl border transition duration-150 shadow-sm {{ $isUnread ? 'bg-gradient-to-r from-slate-900 via-slate-900/90 to-indigo-950/20 border-indigo-500/40 shadow-indigo-950/20' : 'bg-slate-900/50 border-slate-800/80 hover:border-slate-700' }}">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-800/80 pb-3.5 mb-3.5">
                        <div class="flex items-center space-x-3">
                            <div class="w-10 h-10 rounded-xl {{ $isUnread ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/40' : 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20' }} flex items-center justify-center font-bold text-xs shrink-0">
                                {{ strtoupper(substr($msg->from_name ?: $msg->from_email, 0, 2)) }}
                            </div>

                            <div>
                                <div class="flex items-center space-x-2">
                                    <span class="font-bold text-xs sm:text-sm {{ $isUnread ? 'text-white' : 'text-slate-200' }}">{{ $msg->from_name ?: $msg->from_email }}</span>
                                    <span class="text-[11px] text-slate-500 font-mono">&lt;{{ $msg->from_email }}&gt;</span>
                                    @if($isUnread)
                                        <span class="bg-indigo-500 text-white text-[10px] uppercase tracking-wider font-extrabold px-2 py-0.5 rounded-full shadow-sm">NEW</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400 flex items-center space-x-2 mt-0.5">
                                    <span>Received via: <span class="text-indigo-400 font-mono font-medium">{{ $msg->mailbox->email_address }}</span></span>
                                    @if($msg->classification === 'human_reply')
                                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">Human</span>
                                    @elseif($msg->classification === 'auto_reply')
                                        <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-semibold bg-amber-500/10 text-amber-400 border border-amber-500/20">OOO</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center space-x-2.5">
                            <span class="text-[11px] text-slate-500 font-mono">{{ $msg->received_at ? $msg->received_at->diffForHumans() : $msg->created_at->diffForHumans() }}</span>

                            <!-- Mark Read / Unread Toggle -->
                            <form method="POST" action="{{ route('replies.toggle-read', $msg) }}">
                                @csrf
                                <button type="submit" title="{{ $isUnread ? 'Mark as read' : 'Mark as unread' }}" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border transition flex items-center space-x-1 {{ $isUnread ? 'bg-slate-800 hover:bg-slate-700 text-slate-300 border-slate-700' : 'bg-slate-950 hover:bg-slate-800 text-slate-500 hover:text-slate-300 border-slate-850' }}">
                                    @if($isUnread)
                                        <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                        <span>Mark Read</span>
                                    @else
                                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                        </svg>
                                        <span>Unread</span>
                                    @endif
                                </button>
                            </form>

                            @if($msg->thread_id)
                                @php
                                    $gmailUrl = "https://mail.google.com/mail/u/{$msg->mailbox->email_address}/#all/{$msg->thread_id}";
                                @endphp
                                <a href="{{ $gmailUrl }}" target="_blank" class="bg-indigo-600/10 hover:bg-indigo-600 text-indigo-400 hover:text-white border border-indigo-500/30 hover:border-indigo-600 font-semibold px-3 py-1.5 rounded-lg text-xs transition duration-150 flex items-center space-x-1.5">
                                    <span>Open in Gmail</span>
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                    </svg>
                                </a>
                            @endif
                        </div>
                    </div>

                    <div class="text-xs font-semibold {{ $isUnread ? 'text-white' : 'text-slate-300' }} mb-1.5 flex items-center space-x-2">
                        <span class="text-slate-500 font-mono text-[11px]">Subject:</span>
                        <span>{{ $msg->subject ?: '(No Subject)' }}</span>
                    </div>

                    <div class="text-xs text-slate-300 font-mono bg-slate-950/70 p-3.5 rounded-xl border border-slate-850 line-clamp-3 leading-relaxed">
                        {!! htmlspecialchars(html_entity_decode($msg->body_snippet ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_NOQUOTES, 'UTF-8') !!}
                    </div>

                    <!-- Unibox 2.0: Lead Stage, Notes & Direct Reply -->
                    <div x-data="{ replyOpen: false, replyText: '', aiLoading: false }" class="mt-3.5 pt-3 border-t border-slate-800/70 space-y-3">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                            <!-- Lead Stage & Notes Inline Form -->
                            <form method="POST" action="{{ route('replies.stage', $msg) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                <select name="lead_status" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1 text-[11px] font-semibold text-slate-200 focus:ring-1 focus:ring-indigo-500">
                                    @php $curStage = $msg->contact->lead_status ?? 'replied'; @endphp
                                    <option value="replied" {{ $curStage === 'replied' ? 'selected' : '' }}>💬 Replied</option>
                                    <option value="interested" {{ $curStage === 'interested' ? 'selected' : '' }}>🔥 Interested</option>
                                    <option value="converted" {{ $curStage === 'converted' ? 'selected' : '' }}>✅ Converted</option>
                                    <option value="not_interested" {{ $curStage === 'not_interested' ? 'selected' : '' }}>❌ Not Interested</option>
                                </select>
                                <input type="text" name="notes" value="{{ $msg->contact->notes ?? '' }}" placeholder="Quick CRM note..."
                                    class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1 text-[11px] text-slate-200 w-44 sm:w-56 focus:ring-1 focus:ring-indigo-500 focus:outline-none">
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-[11px] font-semibold text-slate-200 border border-slate-700 transition">Save Stage</button>
                            </form>

                            <button type="button" @click="replyOpen = !replyOpen" class="px-3 py-1.5 rounded-lg bg-emerald-600/15 hover:bg-emerald-600 text-emerald-400 hover:text-white border border-emerald-500/30 text-xs font-semibold transition w-fit">
                                <span x-text="replyOpen ? 'Close Reply' : '↩ Reply Here'"></span>
                            </button>
                        </div>

                        <!-- Collapsible Direct Reply Box -->
                        <form x-show="replyOpen" x-cloak method="POST" action="{{ route('replies.reply', $msg) }}" class="bg-slate-950/90 p-4 rounded-xl border border-slate-800 space-y-3">
                            @csrf
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] text-slate-400">Replying to <span class="text-white font-mono">{{ $msg->from_email }}</span> from <span class="text-indigo-400 font-mono">{{ $msg->mailbox->email_address }}</span></span>
                                <button type="button" :disabled="aiLoading" @click="
                                    aiLoading = true;
                                    fetch('{{ route('ai.suggest-reply') }}', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                                        body: JSON.stringify({ subject: @js($msg->subject), body: @js($msg->body_snippet) })
                                    }).then(r => r.json()).then(d => {
                                        aiLoading = false;
                                        if (d.success) { replyText = d.reply; } else { alert(d.error || 'AI error'); }
                                    }).catch(() => { aiLoading = false; alert('AI request failed'); });
                                " class="px-2.5 py-1 rounded-lg bg-violet-600/20 hover:bg-violet-600 text-violet-300 hover:text-white border border-violet-500/30 text-[11px] font-semibold transition">
                                    <span x-text="aiLoading ? '✨ Drafting...' : '✨ AI Suggest Reply'"></span>
                                </button>
                            </div>
                            <textarea name="reply_body" x-model="replyText" rows="4" required placeholder="Type your direct reply here..."
                                class="w-full bg-slate-900 border border-slate-800 rounded-xl p-3 text-xs text-white focus:ring-2 focus:ring-emerald-500 focus:outline-none"></textarea>
                            <div class="flex justify-end">
                                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition shadow-sm">
                                    Send Reply Directly
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pt-2">
            {{ $messages->links() }}
        </div>
    @endif
</div>
@endsection
