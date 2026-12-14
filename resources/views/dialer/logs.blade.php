@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-[#111625] to-[#0c101c] p-6 sm:p-7 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-emerald-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10">
            <div class="flex items-center space-x-3">
                <a href="{{ route('dialer.index') }}" class="text-xs text-indigo-400 hover:text-indigo-300 font-medium">&larr; Back to Power Dialer</a>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white mt-1 flex items-center space-x-2.5">
                <span>Call History &amp; Dispositions</span>
                <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 font-mono font-semibold">{{ $logs->total() }} calls</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">
                Detailed record of all USA outbound cold calling conversations, dispositions, and notes.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <!-- Sync with Twilio Button -->
            <form method="POST" action="{{ route('dialer.logs.sync') }}">
                @csrf
                <button type="submit" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 rounded-xl text-xs font-semibold flex items-center space-x-1.5 transition">
                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                    </svg>
                    <span>Sync Twilio</span>
                </button>
            </form>

            <!-- Filter by Batch/List, Disposition, Date, and Search Notes -->
            <form method="GET" action="{{ route('dialer.logs') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Search notes, name, phone..."
                    class="bg-slate-950 text-white text-xs rounded-xl border border-slate-800 px-3 py-2 w-48 focus:outline-none focus:ring-2 focus:ring-indigo-500">

                @if(auth()->user()?->isAdmin() && isset($agents) && $agents->isNotEmpty())
                    <select name="agent_id" onchange="this.form.submit()" class="bg-slate-950 text-indigo-200 text-xs font-semibold rounded-xl border border-indigo-500/40 px-3 py-2">
                        <option value="">All Team Callers</option>
                        @foreach($agents as $ag)
                            <option value="{{ $ag->id }}" {{ (string)($selectedAgentId ?? '') === (string)$ag->id ? 'selected' : '' }}>
                                👤 {{ $ag->name }} {{ $ag->isAdmin() ? '(Admin)' : '(Agent)' }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <select name="list_id" onchange="this.form.submit()" class="bg-slate-950 text-white text-xs font-semibold rounded-xl border border-slate-800 px-3 py-2">
                    <option value="">All Batches / Lists</option>
                    @foreach(($lists ?? collect()) as $list)
                        <option value="{{ $list->id }}" {{ (string)($selectedListId ?? '') === (string)$list->id ? 'selected' : '' }}>
                            📁 {{ $list->name }}
                        </option>
                    @endforeach
                </select>

                <select name="disposition" onchange="this.form.submit()" class="bg-slate-950 text-white text-xs font-semibold rounded-xl border border-slate-800 px-3 py-2">
                    <option value="">All Dispositions</option>
                    <option value="interested" {{ $selectedDisposition === 'interested' ? 'selected' : '' }}>⭐ Interested</option>
                    <option value="connected" {{ $selectedDisposition === 'connected' ? 'selected' : '' }}>📞 Connected</option>
                    <option value="callback" {{ $selectedDisposition === 'callback' ? 'selected' : '' }}>📅 Callback</option>
                    <option value="gatekeeper" {{ $selectedDisposition === 'gatekeeper' ? 'selected' : '' }}>🛡️ Gatekeeper</option>
                    <option value="left_voicemail" {{ $selectedDisposition === 'left_voicemail' ? 'selected' : '' }}>📼 Left Voicemail</option>
                    <option value="no_answer" {{ $selectedDisposition === 'no_answer' ? 'selected' : '' }}>📵 No Answer</option>
                    <option value="not_interested" {{ $selectedDisposition === 'not_interested' ? 'selected' : '' }}>✖️ Not Interested</option>
                    <option value="skipped" {{ $selectedDisposition === 'skipped' ? 'selected' : '' }}>⏭️ Skipped (Call Later)</option>
                    <option value="dnc" {{ $selectedDisposition === 'dnc' ? 'selected' : '' }}>🚫 DNC</option>
                </select>

                <label class="inline-flex items-center space-x-1.5 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-300 cursor-pointer">
                    <input type="checkbox" name="notes_only" value="1" onchange="this.form.submit()" {{ !empty($notesOnly) ? 'checked' : '' }}
                        class="rounded bg-slate-900 border-slate-700 text-indigo-600 focus:ring-indigo-500">
                    <span>Notes Only</span>
                </label>

                <button type="submit" class="px-3 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold rounded-xl transition">
                    Filter
                </button>

                @if(($selectedDisposition ?? '') !== '' || ($selectedListId ?? '') !== '' || ($search ?? '') !== '' || ($dateFilter ?? 'all') !== 'all' || !empty($notesOnly))
                    <a href="{{ route('dialer.logs') }}" class="px-2.5 py-2 text-xs text-slate-400 hover:text-white transition">Reset</a>
                @endif
            </form>
        </div>
    </div>

    <!-- Daily Date Filter Bar & Call Telemetry Summary -->
    @php
        $tz = $userTz ?? (auth()->user()?->timezone ?: config('app.timezone', 'Asia/Dhaka'));
        $currentDay = !empty($selectedDate) ? \Carbon\Carbon::parse($selectedDate, $tz) : now()->timezone($tz);
        $prevDay = $currentDay->copy()->subDay()->toDateString();
        $nextDay = $currentDay->copy()->addDay()->toDateString();
        $baseQueryParams = array_filter([
            'list_id' => $selectedListId ?? null,
            'disposition' => $selectedDisposition ?? null,
            'search' => $search ?? null,
            'notes_only' => !empty($notesOnly) ? 1 : null,
        ]);
    @endphp
    <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-4 rounded-2xl border border-white/[0.08] shadow-lg shadow-black/25 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] uppercase tracking-wider font-bold text-slate-400 mr-1">📅 Daily Filter:</span>
            <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'all'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition {{ ($dateFilter ?? 'all') === 'all' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700' }}">
                All Time
            </a>
            <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'today'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition {{ ($dateFilter ?? '') === 'today' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700' }}">
                Today
            </a>
            <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'yesterday'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition {{ ($dateFilter ?? '') === 'yesterday' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700' }}">
                Yesterday
            </a>
            <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'last_7_days'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition {{ ($dateFilter ?? '') === 'last_7_days' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-slate-950 text-slate-300 border-slate-800 hover:border-slate-700' }}">
                Last 7 Days
            </a>

            <div class="flex items-center space-x-1 ml-1">
                <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'custom', 'date' => $prevDay])) }}"
                   class="px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-800 hover:border-slate-600 text-slate-300 text-xs font-semibold transition"
                   title="Previous Day ({{ $prevDay }})">
                    &larr; Prev Day
                </a>
                <form method="GET" action="{{ route('dialer.logs') }}" class="inline-flex items-center">
                    @foreach($baseQueryParams as $pk => $pv)
                        <input type="hidden" name="{{ $pk }}" value="{{ $pv }}">
                    @endforeach
                    <input type="hidden" name="date_filter" value="custom">
                    <input type="date" name="date" value="{{ $selectedDate ?? now()->timezone($tz)->toDateString() }}" onchange="this.form.submit()"
                        class="bg-slate-950 text-white text-xs font-mono rounded-lg border border-slate-800 px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </form>
                <a href="{{ route('dialer.logs', array_merge($baseQueryParams, ['date_filter' => 'custom', 'date' => $nextDay])) }}"
                   class="px-2.5 py-1.5 rounded-lg bg-slate-950 border border-slate-800 hover:border-slate-600 text-slate-300 text-xs font-semibold transition"
                   title="Next Day ({{ $nextDay }})">
                    Next Day &rarr;
                </a>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3 text-xs">
            <div class="px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800">
                <span class="text-slate-400">Calls:</span>
                <span class="font-mono font-bold text-white ml-1">{{ $dailyStats['total_calls'] ?? $logs->total() }}</span>
            </div>
            <div class="px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800">
                <span class="text-slate-400">Connected:</span>
                <span class="font-mono font-bold text-emerald-400 ml-1">{{ $dailyStats['connected'] ?? 0 }}</span>
            </div>
            <div class="px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800">
                <span class="text-slate-400">Interested / Callback:</span>
                <span class="font-mono font-bold text-amber-400 ml-1">{{ $dailyStats['interested_or_callback'] ?? 0 }}</span>
            </div>
            <div class="px-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800">
                <span class="text-slate-400">With Notes:</span>
                <span class="font-mono font-bold text-indigo-400 ml-1">{{ $dailyStats['with_notes'] ?? 0 }}</span>
            </div>
        </div>
    </div>

    @if($logs->isEmpty())
        <div class="bg-slate-900/60 p-12 rounded-2xl border border-slate-800/80 text-center space-y-4">
            <span class="text-4xl">📞</span>
            <h3 class="text-base font-bold text-white">No Calls Logged Yet</h3>
            <p class="text-slate-400 text-xs max-w-md mx-auto">
                Once you start dialing dental prospects from the Power Dialer, all your talk times, recordings, and conversation notes will appear here.
            </p>
            <a href="{{ route('dialer.index') }}" class="inline-flex items-center space-x-2 bg-emerald-600 hover:bg-emerald-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition">
                <span>Open Power Dialer &rarr;</span>
            </a>
        </div>
    @else
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 rounded-2xl border border-white/[0.08] overflow-hidden shadow-xl shadow-black/30">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/30 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-white/[0.06]">
                        <tr>
                            <th class="px-5 py-3.5">Prospect / Clinic</th>
                            <th class="px-5 py-3.5">Phone Number</th>
                            <th class="px-5 py-3.5">Disposition</th>
                            <th class="px-5 py-3.5">Duration</th>
                            <th class="px-5 py-3.5">Call Notes</th>
                            <th class="px-5 py-3.5">Called At ({{ $tz }})</th>
                            <th class="px-5 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @foreach($logs as $log)
                            <tr class="hover:bg-white/[0.03] transition-colors duration-150">
                                <td class="px-5 py-3.5">
                                    <div class="font-bold text-white">
                                        {{ $log->contact?->company ?: ($log->contact?->first_name ? $log->contact->first_name . ' ' . $log->contact->last_name : 'Direct Dial') }}
                                    </div>
                                    @if($log->contact?->company && $log->contact?->first_name)
                                        <div class="text-[11px] text-slate-400">Dr. {{ $log->contact->first_name }} {{ $log->contact->last_name }}</div>
                                    @endif
                                    @if($log->contact && $log->contact->lists->isNotEmpty())
                                        <div class="flex flex-wrap gap-1 mt-1">
                                            @foreach($log->contact->lists as $cl)
                                                <span class="px-1.5 py-0.5 rounded bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 text-[10px] font-medium">
                                                    {{ $cl->name }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 font-mono text-emerald-400 font-semibold whitespace-nowrap">
                                    {{ $log->to_number ?: ($log->contact?->display_phone ?: '—') }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $log->disposition_badge['class'] }}">
                                        {{ $log->disposition_badge['label'] }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-slate-300 whitespace-nowrap">
                                    {{ $log->formatted_duration }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-200 max-w-md whitespace-pre-line break-words leading-relaxed">
                                    {{ $log->notes ?: '—' }}
                                    @if($log->performedBy || $log->user)
                                        <span class="block text-[10px] text-indigo-300 font-semibold mt-1">
                                            👤 Called by: {{ $log->performedBy?->name ?? $log->user?->name }}
                                        </span>
                                    @endif
                                    @if($log->callback_at)
                                        <span class="block text-[10px] text-violet-400 font-mono mt-1">📅 Callback: {{ $log->callback_at->timezone($tz)->format('M d, g:i A') }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 font-mono text-slate-400 whitespace-nowrap" title="{{ $log->created_at->timezone($tz)->format('Y-m-d g:i:s A T') }}">
                                    {{ $log->created_at->timezone($tz)->format('M d, g:i A') }}
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    @if($log->contact_id)
                                        <a href="{{ route('dialer.index', ['contact_id' => $log->contact_id, 'list_id' => $selectedListId]) }}"
                                           class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-emerald-600/20 hover:bg-emerald-600/35 text-emerald-300 border border-emerald-500/30 text-[11px] font-semibold transition">
                                            <span>📞 Call Now</span>
                                        </a>
                                    @else
                                        <span class="text-slate-600 text-[11px]">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($logs->hasPages())
                <div class="p-4 border-t border-slate-800">
                    {{ $logs->links() }}
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
