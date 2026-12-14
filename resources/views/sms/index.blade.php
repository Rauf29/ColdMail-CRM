@extends('layouts.app')

@section('content')
<div class="h-[calc(100vh-7.5rem)] flex flex-col" x-data="smsInboxApp()">
    <!-- Top Action Bar -->
    <div class="flex flex-wrap items-center justify-between pb-4 border-b border-slate-800 gap-3 shrink-0">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-indigo-600 to-indigo-400 flex items-center justify-center text-white shadow-lg shadow-indigo-600/20">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                </svg>
            </div>
            <div>
                <h1 class="text-xl font-bold text-white flex items-center space-x-2">
                    <span>2-Way SMS Inbox</span>
                    @if($totalUnreadCount > 0)
                        <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30 animate-pulse">
                            {{ $totalUnreadCount }} unread
                        </span>
                    @endif
                </h1>
                <p class="text-xs text-slate-400">
                    Live prospect two-way text messaging powered by Twilio · <span class="text-indigo-400 font-medium">Caller ID: {{ $callerId ?: 'Not Assigned' }}</span>
                </p>
            </div>
        </div>

        <div class="flex items-center space-x-2">
            <a href="{{ route('dialer.index') }}" class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-800 text-xs font-semibold text-slate-300 hover:text-white hover:border-slate-700 flex items-center space-x-1.5 transition">
                <span>📞 Open Dialer</span>
            </a>
            <button @click="window.location.reload()" class="p-1.5 rounded-lg bg-slate-900 border border-slate-800 text-slate-400 hover:text-white hover:border-slate-700 transition" title="Refresh Inbox">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
            </button>
        </div>
    </div>

    @if(empty($callerId) && !auth()->user()?->isAdmin())
        <div class="mt-3 p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-200 flex items-center gap-2 shrink-0">
            <span>⚠️</span>
            <span><strong>Your Twilio number is not assigned yet.</strong> Please contact your Admin to assign a dedicated Twilio number before sending SMS.</span>
        </div>
    @endif

    <!-- Main Dual-Pane Container -->
    <div class="flex-1 grid grid-cols-1 lg:grid-cols-12 gap-4 mt-4 overflow-hidden min-h-0">
        <!-- Left: Conversations List (col-4) -->
        <div class="lg:col-span-4 bg-slate-900/60 border border-slate-800 rounded-2xl flex flex-col overflow-hidden">
            <!-- Search & Filter -->
            <div class="p-3 border-b border-slate-800 bg-slate-950/40">
                <div class="relative">
                    <input type="text" x-model="searchQuery" placeholder="Search conversations..."
                        class="w-full pl-8 pr-3 py-1.5 bg-slate-900 border border-slate-800 rounded-xl text-xs text-slate-200 placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                    <svg class="w-3.5 h-3.5 text-slate-500 absolute left-2.5 top-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
            </div>

            <!-- Thread List -->
            <div class="flex-1 overflow-y-auto divide-y divide-slate-800/60 custom-scrollbar">
                @forelse($threads as $cleanNum => $thread)
                    @php
                        $isSelected = ($activePhone === $cleanNum || $activePhone === $thread['phone']);
                    @endphp
                    <a href="{{ route('sms.index', ['phone' => $cleanNum]) }}"
                       class="block p-3.5 transition {{ $isSelected ? 'bg-indigo-950/30 border-l-4 border-indigo-500' : 'hover:bg-slate-850/60' }}"
                       x-show="matchesSearch('{{ strtolower($thread['contact']?->first_name . ' ' . $thread['contact']?->last_name . ' ' . $thread['phone'] . ' ' . $thread['last_message']) }}')">
                        <div class="flex items-start justify-between">
                            <div class="flex items-center space-x-2.5 truncate">
                                <div class="w-8 h-8 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-xs font-bold text-slate-300 shrink-0">
                                    @if($thread['contact'])
                                        {{ strtoupper(substr($thread['contact']->first_name, 0, 1)) }}
                                    @else
                                        #
                                    @endif
                                </div>
                                <div class="truncate">
                                    <h4 class="text-xs font-semibold text-white truncate">
                                        @if($thread['contact'])
                                            {{ $thread['contact']->first_name }} {{ $thread['contact']->last_name }}
                                        @else
                                            {{ $thread['phone'] }}
                                        @endif
                                    </h4>
                                    <p class="text-[11px] text-slate-400 font-mono">{{ $thread['phone'] }}</p>
                                </div>
                            </div>
                            <div class="text-right shrink-0 ml-2">
                                <span class="text-[10px] text-slate-500">{{ $thread['last_message_at']?->diffForHumans(null, true) }}</span>
                                @if($thread['unread_count'] > 0)
                                    <div>
                                        <span class="inline-block px-1.5 py-0.2 bg-emerald-500 text-slate-950 font-bold rounded-full text-[10px] animate-pulse">
                                            {{ $thread['unread_count'] }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-slate-300 truncate">
                            @if($thread['direction'] === 'outbound')
                                <span class="text-slate-500">You:</span>
                            @endif
                            {{ $thread['last_message'] }}
                        </p>
                    </a>
                @empty
                    <div class="p-8 text-center text-slate-500">
                        <svg class="w-10 h-10 mx-auto mb-2 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                        </svg>
                        <p class="text-xs font-medium">No SMS conversations yet</p>
                        <p class="text-[11px] text-slate-600 mt-1">Send a direct SMS from the dialer or wait for inbound replies.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Right: Active Thread Chat Stream (col-8) -->
        <div class="lg:col-span-8 bg-slate-900/60 border border-slate-800 rounded-2xl flex flex-col overflow-hidden">
            @if($activePhone)
                <!-- Chat Header -->
                <div class="p-3.5 border-b border-slate-800 bg-slate-950/40 flex items-center justify-between shrink-0">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-indigo-500 to-emerald-400 flex items-center justify-center text-slate-950 font-bold text-xs shadow-md">
                            @if($activeContact)
                                {{ strtoupper(substr($activeContact->first_name ?: ($activeContact->company ?: 'P'), 0, 1)) }}
                            @else
                                📱
                            @endif
                        </div>
                        <div>
                            <div class="flex items-center space-x-2">
                                <h3 class="text-sm font-semibold text-white">
                                    @if($activeContact)
                                        {{ trim(($activeContact->first_name ?? '') . ' ' . ($activeContact->last_name ?? '')) ?: ($activeContact->company ?: 'Lead #' . $activeContact->id) }}
                                    @else
                                        Prospect
                                    @endif
                                </h3>
                                @if($activeContact?->company)
                                    <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-slate-800 text-slate-300 border border-slate-700">
                                        {{ $activeContact->company }}
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-400 font-mono">{{ $activePhone }}</p>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2">
                        @if($activeContact)
                            <a href="{{ route('dialer.index', ['contact_id' => $activeContact->id]) }}"
                               class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-slate-950 font-bold text-xs flex items-center space-x-1.5 shadow-md shadow-emerald-500/20 transition">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                </svg>
                                <span>Voice Call</span>
                            </a>
                            <a href="{{ route('contacts.show', $activeContact->id) }}" target="_blank"
                               class="px-3 py-1.5 rounded-lg bg-indigo-600/20 hover:bg-indigo-600/30 border border-indigo-500/30 text-indigo-300 hover:text-white text-xs font-semibold transition">
                                👤 Contact Details
                            </a>
                        @else
                            <a href="{{ route('contacts.index', ['search' => preg_replace('/[^\d]/', '', (string) $activePhone)]) }}"
                               class="px-3 py-1.5 rounded-lg bg-slate-900 border border-slate-800 text-slate-300 hover:text-white text-xs transition">
                                🔍 Search Contacts
                            </a>
                        @endif
                    </div>
                </div>

                <!-- Messages Stream -->
                <div class="flex-1 p-4 overflow-y-auto space-y-3.5 custom-scrollbar bg-slate-950/20" id="chatStream">
                    @forelse($activeMessages as $msg)
                        @if($msg->direction === 'outbound')
                            <!-- Outbound Bubble (Right) -->
                            <div class="flex justify-end">
                                <div class="max-w-[80%] sm:max-w-[70%]">
                                    <div class="p-3 rounded-2xl rounded-tr-sm bg-indigo-600 text-white text-xs leading-relaxed shadow-md shadow-indigo-600/10">
                                        {{ $msg->body }}
                                    </div>
                                    <div class="flex items-center justify-end space-x-1.5 mt-1 text-[10px] text-slate-500">
                                        <span>{{ $msg->created_at->format('g:i A') }}</span>
                                        <span>·</span>
                                        <span class="capitalize">{{ $msg->status }}</span>
                                    </div>
                                </div>
                            </div>
                        @else
                            <!-- Inbound Bubble (Left) -->
                            <div class="flex justify-start">
                                <div class="max-w-[80%] sm:max-w-[70%]">
                                    <div class="p-3 rounded-2xl rounded-tl-sm bg-slate-800 border border-slate-700/80 text-slate-100 text-xs leading-relaxed shadow-sm">
                                        {{ $msg->body }}
                                    </div>
                                    <div class="flex items-center space-x-1.5 mt-1 text-[10px] text-slate-500">
                                        <span>{{ $msg->created_at->format('g:i A') }}</span>
                                        <span>·</span>
                                        <span class="text-emerald-400 font-medium">Inbound SMS</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @empty
                        <div class="h-full flex flex-col items-center justify-center text-center text-slate-500">
                            <p class="text-xs">No message history found for this phone number.</p>
                        </div>
                    @endforelse
                </div>

                <!-- Quick Snippets Bar -->
                <div class="px-4 py-2 bg-slate-950/50 border-t border-slate-800 flex items-center space-x-2 overflow-x-auto no-scrollbar shrink-0">
                    <span class="text-[10px] uppercase font-bold text-slate-500 shrink-0">Quick:</span>
                    <button type="button" @click="insertTemplate('Hi, thanks for reaching back out! Are you free for a quick 3-minute chat today?')"
                        class="px-2.5 py-1 rounded-md bg-slate-900 border border-slate-800 text-[11px] text-slate-300 hover:text-white hover:border-slate-700 whitespace-nowrap transition">
                        Quick Call Invite
                    </button>
                    <button type="button" @click="insertTemplate('Just sent over the full audit details to your email! Let me know if you received it.')"
                        class="px-2.5 py-1 rounded-md bg-slate-900 border border-slate-800 text-[11px] text-slate-300 hover:text-white hover:border-slate-700 whitespace-nowrap transition">
                        Audit Follow-up
                    </button>
                    <button type="button" @click="insertTemplate('Sounds good, what time tomorrow works best for your schedule?')"
                        class="px-2.5 py-1 rounded-md bg-slate-900 border border-slate-800 text-[11px] text-slate-300 hover:text-white hover:border-slate-700 whitespace-nowrap transition">
                        Time Slot
                    </button>
                </div>

                <!-- Reply Composer Box -->
                <div class="p-3 bg-slate-950 border-t border-slate-800 shrink-0">
                    <form @submit.prevent="sendSmsReply">
                        <div class="relative">
                            <textarea
                                x-model="replyText"
                                @keydown.ctrl.enter="sendSmsReply"
                                @keydown.meta.enter="sendSmsReply"
                                rows="2"
                                placeholder="Type your SMS reply... (Ctrl + Enter to send)"
                                class="w-full bg-slate-900 border border-slate-800 rounded-xl p-3 pr-24 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 resize-none"
                                :disabled="sending"></textarea>

                            <div class="absolute right-2.5 bottom-3 flex items-center space-x-2">
                                <span class="text-[10px] font-mono text-slate-500" x-text="replyText.length + '/160'"></span>
                                <button
                                    type="submit"
                                    :disabled="sending || !replyText.trim()"
                                    class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white font-semibold text-xs flex items-center space-x-1 shadow transition">
                                    <template x-if="!sending">
                                        <div class="flex items-center space-x-1">
                                            <span>Send</span>
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                            </svg>
                                        </div>
                                    </template>
                                    <template x-if="sending">
                                        <svg class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                        </svg>
                                    </template>
                                </button>
                            </div>
                        </div>
                    </form>
                    <div x-show="errorMessage" x-cloak class="mt-2 text-xs text-red-400" x-text="errorMessage"></div>
                </div>
            @else
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center text-slate-500">
                    <div class="w-16 h-16 rounded-2xl bg-slate-900 border border-slate-800 flex items-center justify-center text-2xl mb-3 text-slate-400">
                        💬
                    </div>
                    <h3 class="text-sm font-semibold text-white">Select a Conversation</h3>
                    <p class="text-xs text-slate-400 max-w-sm mt-1">
                        Choose an active SMS thread from the left sidebar to read prospect responses and chat directly in real-time.
                    </p>
                </div>
            @endif
        </div>
    </div>
</div>

<script>
function smsInboxApp() {
    return {
        searchQuery: '',
        activePhone: @json($activePhone),
        replyText: '',
        sending: false,
        errorMessage: '',

        init() {
            this.scrollToBottom();
            // Optional: poll every 10s if chat is open
            if (this.activePhone) {
                setInterval(() => {
                    // Silent background update check could be done or refresh
                }, 10000);
            }
        },

        matchesSearch(text) {
            if (!this.searchQuery) return true;
            return text.includes(this.searchQuery.toLowerCase());
        },

        insertTemplate(text) {
            this.replyText = text;
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const el = document.getElementById('chatStream');
                if (el) {
                    el.scrollTop = el.scrollHeight;
                }
            });
        },

        async sendSmsReply() {
            if (!this.replyText.trim() || !this.activePhone || this.sending) return;

            this.sending = true;
            this.errorMessage = '';

            try {
                const res = await fetch("{{ route('sms.reply') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        phone: this.activePhone,
                        message: this.replyText
                    })
                });

                const data = await res.json();

                if (res.ok && data.success) {
                    this.replyText = '';
                    window.location.reload();
                } else {
                    this.errorMessage = data.error || 'Failed to send reply.';
                }
            } catch (err) {
                this.errorMessage = 'Network error while sending SMS.';
            } finally {
                this.sending = false;
            }
        }
    };
}
</script>
@endsection
