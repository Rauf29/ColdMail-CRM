@extends('layouts.app')

@section('content')
<div class="space-y-7">
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 rounded-2xl border border-slate-800/80">
        <h1 class="text-xl sm:text-2xl font-bold text-white">Outreach Analytics Breakdown</h1>
        <p class="text-xs sm:text-sm text-slate-400 mt-1">Step-wise reply rates, mailbox bounce health, and list conversion performance.</p>
    </div>

    <!-- Step-wise Reply Rate -->
    <div class="bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-4">
        <h2 class="text-sm font-bold text-white">Step-wise Reply Rate</h2>
        @if(empty($stepStats))
            <p class="text-xs text-slate-500">No campaign steps sent yet.</p>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                @foreach($stepStats as $st)
                    <div class="p-4 rounded-xl bg-slate-950 border border-slate-850">
                        <div class="text-xs font-bold text-indigo-400 font-mono">Step {{ $st['step_number'] }}</div>
                        <div class="text-2xl font-extrabold text-white mt-1">{{ $st['rate'] }}%</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">{{ $st['replied'] }} replies out of {{ $st['sent'] }} sent</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Mailbox-wise Bounce & Health -->
        <div class="bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-4">
            <h2 class="text-sm font-bold text-white">Mailbox-wise Bounce & Health</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2">Mailbox</th>
                            <th class="py-2">Sent</th>
                            <th class="py-2">Bounce %</th>
                            <th class="py-2 text-right">Health</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach($mailboxes as $m)
                            <tr>
                                <td class="py-2.5 text-white font-mono">{{ $m['email'] }}</td>
                                <td class="py-2.5 text-slate-300">{{ $m['sent'] }}</td>
                                <td class="py-2.5 {{ $m['bounce_rate'] > 4 ? 'text-rose-400 font-bold' : 'text-slate-300' }}">{{ $m['bounce_rate'] }}%</td>
                                <td class="py-2.5 text-right font-mono font-bold {{ $m['health_score'] >= 80 ? 'text-emerald-400' : 'text-amber-400' }}">{{ $m['health_score'] }}/100</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- List-wise Results -->
        <div class="bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-4">
            <h2 class="text-sm font-bold text-white">List-wise Lead Results</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-800">
                        <tr>
                            <th class="py-2">List Name</th>
                            <th class="py-2">Leads</th>
                            <th class="py-2">Replied</th>
                            <th class="py-2 text-right">Converted</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60">
                        @foreach($lists as $l)
                            <tr>
                                <td class="py-2.5 text-white font-semibold">{{ $l['name'] }}</td>
                                <td class="py-2.5 text-slate-300">{{ $l['total'] }}</td>
                                <td class="py-2.5 text-emerald-400">{{ $l['replied'] }} ({{ $l['reply_rate'] }}%)</td>
                                <td class="py-2.5 text-right text-indigo-400 font-bold">{{ $l['converted'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
