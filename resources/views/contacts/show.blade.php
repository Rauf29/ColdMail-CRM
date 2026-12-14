@extends('layouts.app')

@section('content')
@php
    $tz = $userTz ?? (auth()->user()?->timezone ?: config('app.timezone', 'Asia/Dhaka'));
    $contactTz = $contact->resolveTimezone();
    $contactLocalTime = $contactTz ? now()->setTimezone($contactTz) : null;
    $isDnc = $contact->call_disposition === 'dnc' || $contact->lead_status === 'unsubscribed';
    $isSafeToCall = !$isDnc && $contactTz && $contact->isWithinLocalBusinessHours(8, 17);

    $rawWebsite = trim((string) ($contact->website ?? ''));
    $isMapsOnlyUrl = $rawWebsite !== '' && str_contains(strtolower($rawWebsite), 'google.com/maps');
    $hasWebsite = $rawWebsite !== '' && !$isMapsOnlyUrl;

    $mapsUrl = $contact->getCustomVariable(['google maps url', 'google_maps_url', 'maps_url']) ?: ($isMapsOnlyUrl ? $rawWebsite : null);
    $mapsRank = $contact->getCustomVariable(['google maps rank', 'google_maps_rank', 'rank']);
    $mapsPage = $contact->getCustomVariable(['google maps page', 'google_maps_page', 'page']);
    $rating = $contact->getCustomVariable(['rating', 'stars']);
    $reviewsCount = $contact->getCustomVariable(['reviews count', 'reviews_count', 'reviews']);
    $targetKeyword = $contact->getCustomVariable(['target keyword', 'target_keyword']);
    $searchLocation = $contact->getCustomVariable(['search location', 'search_location', 'target location', 'target_location', 'actual city', 'actual_city', 'city']);
    $fullAddress = $contact->getCustomVariable(['address', 'full_address']);
    $priorityStatus = $contact->getCustomVariable(['priority status', 'priority_status']);
    $batchId = $contact->getCustomVariable(['batch id', 'batch_id']);
@endphp

<div class="max-w-6xl mx-auto space-y-6">
    <!-- Top Header -->
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 rounded-2xl border border-slate-800/80 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="space-y-1.5">
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold text-white">
                    {{ $contact->company ?: ($contact->full_name ?: $contact->email) }}
                </h1>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                    {{ ucfirst(str_replace('_', ' ', $contact->lead_status ?? 'new')) }}
                </span>
                @if($contact->call_disposition)
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
                        Call: {{ ucfirst(str_replace('_', ' ', $contact->call_disposition)) }}
                    </span>
                @endif
                @if($contact->display_phone)
                    @if($isDnc)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-500/20 text-red-300 border border-red-500/40">🚫 DNC</span>
                    @elseif($isSafeToCall)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                            🟢 Safe to Call ({{ $contactLocalTime->format('g:i A') }} {{ $contactTz }})
                        </span>
                    @elseif($contactLocalTime)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                            🌙 After Hours ({{ $contactLocalTime->format('g:i A') }} {{ $contactTz }})
                        </span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-800 text-slate-400 border border-slate-700">⚠️ Unknown Timezone</span>
                    @endif
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-400">
                @if($contact->full_name)
                    <span>👤 <strong class="text-slate-200">{{ $contact->full_name }}</strong></span>
                @endif
                @if($contact->display_phone)
                    <span class="font-mono text-emerald-400 font-semibold">📞 {{ $contact->display_phone }}</span>
                @endif
                <span class="font-mono">✉️ {{ $contact->email }}</span>
                @if($fullAddress)
                    <span>📍 {{ $fullAddress }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if($contact->display_phone)
                <a href="{{ route('dialer.index', ['contact_id' => $contact->id]) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition shadow-lg shadow-emerald-600/20">
                    📞 Open in Dialer
                </a>
                <a href="{{ route('sms.index', ['phone' => preg_replace('/[^\d+]/', '', $contact->display_phone)]) }}" class="px-3.5 py-2 rounded-xl bg-indigo-600/20 hover:bg-indigo-600/35 border border-indigo-500/30 text-indigo-300 text-xs font-semibold transition">
                    💬 SMS Thread
                </a>
            @endif
            <a href="{{ route('contacts.index') }}" class="px-3.5 py-2 rounded-xl border border-slate-800 text-xs font-semibold text-slate-300 hover:text-white">&larr; Back to Contacts</a>
        </div>
    </div>

    <!-- Rich Prospect Intelligence Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Lead Source / Batches -->
        <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 space-y-2">
            <div class="text-[11px] uppercase tracking-wider font-bold text-slate-400">📁 Lead Source &amp; Lists</div>
            <div class="flex flex-wrap gap-1.5">
                @forelse($contact->lists as $list)
                    <a href="{{ route('contacts.index', ['list_id' => $list->id]) }}" class="px-2 py-0.5 rounded-lg bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 text-xs font-semibold hover:bg-indigo-500/25 transition">
                        {{ $list->name }}
                    </a>
                @empty
                    <span class="text-xs text-slate-500">No list assigned</span>
                @endforelse
            </div>
            @if($priorityStatus || $batchId)
                <div class="text-[11px] text-slate-400 pt-1">
                    @if($batchId) <span>Batch #{{ $batchId }}</span> @endif
                    @if($priorityStatus) <span class="block text-amber-300 font-medium">{{ $priorityStatus }}</span> @endif
                </div>
            @endif
        </div>

        <!-- Website Status -->
        <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 space-y-2">
            <div class="text-[11px] uppercase tracking-wider font-bold text-slate-400">🌐 Website Status</div>
            @if($hasWebsite)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                    ✅ Has Website
                </span>
                <a href="{{ str_starts_with($rawWebsite, 'http') ? $rawWebsite : 'https://' . $rawWebsite }}" target="_blank" rel="noopener noreferrer"
                   class="block text-xs text-indigo-400 hover:underline truncate font-mono" title="{{ $rawWebsite }}">
                    {{ $rawWebsite }} &nearr;
                </a>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-500/15 text-rose-300 border border-rose-500/30">
                    🔥 No Website
                </span>
                <p class="text-[11px] text-slate-400">High-intent web design / SEO prospect.</p>
            @endif
        </div>

        <!-- Google Maps & Search Position -->
        <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider font-bold text-slate-400">📍 Google Maps &amp; Reviews</div>
            <div class="flex items-baseline gap-3">
                <div>
                    <span class="text-lg font-bold text-amber-400 font-mono">{{ $mapsRank ?: '—' }}</span>
                    @if($mapsPage) <span class="text-[11px] text-slate-400">({{ $mapsPage }})</span> @endif
                </div>
                @if($rating || $reviewsCount !== null)
                    <div class="text-xs font-mono text-slate-200">
                        ⭐ {{ $rating ?: '0' }} <span class="text-slate-400">({{ $reviewsCount ?? 0 }} reviews)</span>
                    </div>
                @endif
            </div>
            <div class="text-[11px] text-slate-400">
                @if($targetKeyword) <span>Keyword: <strong class="text-slate-200">{{ $targetKeyword }}</strong></span> @endif
                @if($searchLocation) <span class="block">Location: <strong class="text-slate-200">{{ $searchLocation }}</strong></span> @endif
            </div>
            @if($mapsUrl)
                <a href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer" class="inline-block text-[11px] text-indigo-400 hover:underline">
                    View on Google Maps &nearr;
                </a>
            @endif
        </div>

        <!-- Local Time & Last Contacted -->
        <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800/80 space-y-1.5">
            <div class="text-[11px] uppercase tracking-wider font-bold text-slate-400">🕒 Timezone &amp; Activity</div>
            <div class="text-xs text-slate-200 font-mono">
                @if($contactLocalTime)
                    {{ $contactLocalTime->format('g:i A') }} <span class="text-slate-400">({{ $contactTz }})</span>
                @else
                    <span class="text-slate-500">Timezone not set</span>
                @endif
            </div>
            <div class="text-[11px] text-slate-400 space-y-0.5 pt-1">
                <div>Last Called: <span class="text-slate-200 font-mono">{{ $contact->last_called_at ? $contact->last_called_at->timezone($tz)->format('M d, Y g:i A') : 'Never' }}</span></div>
                <div>Last Emailed: <span class="text-slate-200 font-mono">{{ $contact->last_contacted_at ? $contact->last_contacted_at->timezone($tz)->format('M d, Y g:i A') : 'Never' }}</span></div>
            </div>
            @if(!empty($contact->tags))
                <div class="flex flex-wrap gap-1 pt-1">
                    @foreach($contact->tags as $t)
                        <span class="px-1.5 py-0.5 rounded text-[10px] bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">#{{ $t }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Lead CRM Sidebar -->
        <div class="space-y-5">
            <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-4">
                <h2 class="text-sm font-bold text-white border-b border-slate-800 pb-2.5">Lead CRM &amp; Follow-up</h2>
                <form action="{{ route('contacts.timeline-meta', $contact) }}" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Lead Stage</label>
                        <select name="lead_status" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                            @foreach(['new', 'in_progress', 'replied', 'interested', 'converted', 'not_interested', 'bounced', 'unsubscribed'] as $st)
                                <option value="{{ $st }}" {{ ($contact->lead_status ?? 'new') === $st ? 'selected' : '' }}>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Recipient Timezone</label>
                        <input type="text" name="timezone" value="{{ $contact->timezone ?: $contactTz }}" placeholder="e.g. America/Chicago"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Follow-up Reminder</label>
                        <input type="datetime-local" name="follow_up_at" value="{{ $contact->follow_up_at?->format('Y-m-d\TH:i') }}"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Private Notes</label>
                        <textarea name="notes" rows="4" class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white">{{ $contact->notes }}</textarea>
                    </div>
                    <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-500 text-white font-semibold py-2 rounded-xl text-xs transition">Save CRM Details</button>
                </form>

                <!-- Website & Competitor Intelligence -->
                <div class="pt-3 border-t border-slate-800 space-y-3">
                    <span class="text-xs font-bold text-white flex items-center gap-1.5">
                        <span>⚡ AI Audit &amp; Benchmark</span>
                    </span>

                    @php
                        $latestAudit = $contact->latestWebsiteAudit;
                        $latestComp = $contact->latestCompetitorAnalysis;
                    @endphp

                    @if($latestAudit)
                        <div class="p-3 bg-slate-950/80 rounded-xl border border-slate-850 text-xs space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-indigo-400 font-bold font-mono">Audit: {{ $latestAudit->load_time_seconds }}s</span>
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300">{{ $latestAudit->cms }}</span>
                            </div>
                            <p class="text-slate-400 text-[11px] leading-relaxed">{{ $latestAudit->audit_summary }}</p>
                        </div>
                    @endif

                    @if($latestComp)
                        <div class="p-3 bg-slate-950/80 rounded-xl border border-slate-850 text-xs space-y-1">
                            <div class="text-[10px] text-purple-400 font-bold uppercase tracking-wider">Top Competitor</div>
                            <div class="font-bold text-white">{{ $latestComp->competitor_name }}</div>
                            <div class="text-amber-400 text-[11px] font-mono">{{ $latestComp->rating }}★ ({{ $latestComp->review_count }} reviews) &bull; {{ $latestComp->rank }}</div>
                        </div>
                    @endif
                </div>
            </div>

            @if(!empty($contact->custom_variables))
                <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-2.5">
                    <h2 class="text-sm font-bold text-white border-b border-slate-800 pb-2">Lead Sheet Attributes</h2>
                    <div class="space-y-1.5 text-xs">
                        @foreach($contact->custom_variables as $k => $v)
                            @if(!empty($v))
                                <div class="flex items-start justify-between gap-2 py-1 border-b border-slate-800/50 last:border-0">
                                    <span class="text-slate-400 font-mono text-[11px] shrink-0">{{ $k }}:</span>
                                    <span class="text-slate-200 text-right break-all text-[11px]">{{ $v }}</span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Chronological Timelines: Calls, SMS, Campaigns, Emails -->
        <div class="lg:col-span-2 space-y-5">
            <!-- Call History & Notes -->
            <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                    <h2 class="text-sm font-bold text-white">📞 Call History &amp; Notes ({{ isset($callLogs) ? $callLogs->count() : 0 }})</h2>
                    @if($contact->display_phone)
                        <a href="{{ route('dialer.index', ['contact_id' => $contact->id]) }}" class="text-xs text-emerald-400 hover:underline font-semibold">+ Call Lead</a>
                    @endif
                </div>
                @forelse(($callLogs ?? collect()) as $log)
                    <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-850 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $log->disposition_badge['class'] }}">
                                    {{ $log->disposition_badge['label'] }}
                                </span>
                                <span class="font-mono text-[11px] text-slate-400">{{ $log->formatted_duration }}</span>
                            </div>
                            <span class="text-[11px] font-mono text-slate-400">{{ $log->created_at->timezone($tz)->format('M d, Y g:i A') }}</span>
                        </div>
                        <p class="text-slate-200 whitespace-pre-line break-words leading-relaxed">{{ $log->notes ?: 'No notes recorded.' }}</p>
                        @if($log->callback_at)
                            <div class="text-[11px] text-violet-400 font-mono">📅 Scheduled Callback: {{ $log->callback_at->timezone($tz)->format('M d, Y g:i A') }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No calls logged for this contact yet.</p>
                @endforelse
            </div>

            <!-- SMS History -->
            <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-800 pb-2.5">
                    <h2 class="text-sm font-bold text-white">💬 SMS History ({{ isset($smsMessages) ? $smsMessages->count() : 0 }})</h2>
                    @if($contact->display_phone)
                        <a href="{{ route('sms.index', ['phone' => preg_replace('/[^\d+]/', '', $contact->display_phone)]) }}" class="text-xs text-indigo-400 hover:underline font-semibold">Open SMS Inbox &rarr;</a>
                    @endif
                </div>
                @forelse(($smsMessages ?? collect()) as $sms)
                    <div class="p-3.5 rounded-xl bg-slate-950 border {{ $sms->direction === 'inbound' ? 'border-indigo-500/30' : 'border-slate-850' }} space-y-1 text-xs">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-bold {{ $sms->direction === 'inbound' ? 'text-indigo-400' : 'text-emerald-400' }}">
                                {{ $sms->direction === 'inbound' ? '↙ Inbound SMS' : '↗ Outbound SMS' }}
                            </span>
                            <span class="text-slate-500 font-mono">{{ $sms->created_at->timezone($tz)->format('M d, Y g:i A') }}</span>
                        </div>
                        <p class="text-slate-200 whitespace-pre-line break-words">{{ $sms->body }}</p>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No SMS messages recorded for this contact yet.</p>
                @endforelse
            </div>

            <!-- Campaign Enrollment History -->
            <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-3">
                <h2 class="text-sm font-bold text-white border-b border-slate-800 pb-2.5">Campaign Enrollment History</h2>
                @forelse($contact->campaignRecipients as $rec)
                    <div class="p-3 rounded-xl bg-slate-950 border border-slate-850 flex items-center justify-between text-xs">
                        <div>
                            <span class="font-bold text-white">{{ $rec->campaign?->name ?? 'Campaign' }}</span>
                            <span class="text-slate-400 block text-[11px]">Step {{ $rec->current_step_number }} &bull; Mailbox: {{ $rec->mailbox?->email_address ?? 'Unassigned' }}</span>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-mono bg-slate-800 text-indigo-300">{{ $rec->status }}</span>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">Not enrolled in any campaigns yet.</p>
                @endforelse
            </div>

            <!-- Email Conversation Timeline -->
            <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-3">
                <h2 class="text-sm font-bold text-white border-b border-slate-800 pb-2.5">Email Conversation Timeline ({{ $messages->count() }})</h2>
                @forelse($messages as $m)
                    <div class="p-4 rounded-xl bg-slate-950 border {{ $m->direction === 'incoming' ? 'border-indigo-500/30' : 'border-slate-850' }} space-y-1.5">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-bold {{ $m->direction === 'incoming' ? 'text-indigo-400' : 'text-emerald-400' }}">
                                {{ $m->direction === 'incoming' ? '↙ Incoming Reply' : '↗ Outgoing Reply' }}
                                @if($m->ai_intent) ({{ ucfirst(str_replace('_', ' ', $m->ai_intent)) }}) @endif
                            </span>
                            <span class="text-slate-500 font-mono">{{ ($m->received_at ?? $m->created_at)->timezone($tz)->format('M d, Y g:i A') }}</span>
                        </div>
                        <div class="text-xs font-semibold text-white">{{ $m->subject ?: '(No Subject)' }}</div>
                        <div class="text-xs text-slate-300 font-mono">{{ html_entity_decode($m->body_snippet ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</div>
                    </div>
                @empty
                    <p class="text-xs text-slate-500">No messages recorded for this contact yet.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
