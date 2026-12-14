@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <!-- Agent Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                    Agent Workspace
                </span>
                <h1 class="text-2xl font-bold text-white tracking-tight">Welcome, {{ $user->name }}</h1>
            </div>
            <p class="text-sm text-slate-400 mt-1 flex flex-wrap items-center gap-2">
                <span>Your dedicated Calling & SMS Dashboard</span>
                <span>•</span>
                @if(!empty($assignedPhoneNumber))
                    <span class="font-mono text-xs px-2 py-0.5 rounded-md bg-slate-800 border border-slate-700 text-indigo-300">
                        My Twilio Line: {{ $assignedPhoneNumber }}
                    </span>
                @else
                    <span class="font-mono text-xs px-2 py-0.5 rounded-md bg-amber-500/15 border border-amber-500/30 text-amber-300">
                        My Twilio Line: Not Assigned (Contact Admin)
                    </span>
                @endif
            </p>
        </div>

        <div class="flex items-center gap-2.5">
            <div class="inline-flex rounded-xl bg-slate-900 border border-slate-800 p-1 text-xs">
                <a href="{{ route('dashboard', ['range' => 7]) }}" class="px-3 py-1.5 rounded-lg font-semibold {{ $range === 7 ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white' }}">7 Days</a>
                <a href="{{ route('dashboard', ['range' => 30]) }}" class="px-3 py-1.5 rounded-lg font-semibold {{ $range === 30 ? 'bg-indigo-600 text-white' : 'text-slate-400 hover:text-white' }}">30 Days</a>
            </div>
            <a href="{{ route('dialer.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-500/20 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path></svg>
                Open Power Dialer
            </a>
        </div>
    </div>

    @if(empty($assignedPhoneNumber))
        <div class="p-4 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-200 flex items-start gap-3">
            <svg class="w-5 h-5 text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>
                <p class="text-sm font-bold text-amber-300">Twilio Number Not Assigned</p>
                <p class="text-xs text-amber-200/80 mt-0.5">
                    Your calling & SMS phone number has not been assigned yet. Please contact your Admin to assign a dedicated Twilio number to your account before placing calls or sending SMS.
                </p>
            </div>
        </div>
    @endif

    <!-- Today's Calling KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Calls Today</div>
            <div class="mt-2 text-3xl font-bold text-white">{{ $callsTodayCount }}</div>
            <div class="mt-1 text-xs text-slate-400">{{ $connectedCallsTodayCount }} connected</div>
        </div>

        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Talk Time Today</div>
            <div class="mt-2 text-3xl font-bold text-indigo-400">{{ $talkTimeTodayMinutes }} <span class="text-base font-medium text-slate-400">min</span></div>
            <div class="mt-1 text-xs text-slate-400">{{ $periodTotalTalkTimeMinutes }} min in last {{ $range }}d</div>
        </div>

        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Interested Today</div>
            <div class="mt-2 text-3xl font-bold text-emerald-400">{{ $interestedCallsTodayCount }}</div>
            <div class="mt-1 text-xs text-slate-400">{{ $periodInterestedCalls }} in last {{ $range }}d</div>
        </div>

        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-5">
            <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">My Leads & Unread SMS</div>
            <div class="mt-2 text-3xl font-bold text-white">{{ $totalLeadsCount }}</div>
            <div class="mt-1 text-xs text-amber-300">{{ $unreadSmsCount }} unread SMS • {{ $convertedLeadsCount }} converted</div>
        </div>
    </div>

    <!-- Quick Actions + Period Summary -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-6 space-y-4">
            <h2 class="text-base font-bold text-white">{{ $range }}-Day Calling Summary</h2>
            <div class="space-y-3 text-sm">
                <div class="flex items-center justify-between py-2 border-b border-slate-800">
                    <span class="text-slate-400">Total Calls Placed</span>
                    <span class="font-bold text-white">{{ $periodTotalCalls }}</span>
                </div>
                <div class="flex items-center justify-between py-2 border-b border-slate-800">
                    <span class="text-slate-400">Connected Calls</span>
                    <span class="font-bold text-emerald-400">{{ $periodTotalConnected }} ({{ $periodConnectionRate }}%)</span>
                </div>
                <div class="flex items-center justify-between py-2 border-b border-slate-800">
                    <span class="text-slate-400">Callbacks Scheduled</span>
                    <span class="font-bold text-amber-300">{{ $callDispositionsBreakdown['callback'] ?? 0 }}</span>
                </div>
                <div class="flex items-center justify-between py-2">
                    <span class="text-slate-400">Voicemails Left</span>
                    <span class="font-bold text-slate-200">{{ $callDispositionsBreakdown['left_voicemail'] ?? 0 }}</span>
                </div>
            </div>

            <div class="pt-2 grid grid-cols-2 gap-2.5">
                <a href="{{ route('contacts.index') }}" class="text-center py-2.5 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-white border border-slate-700 transition">
                    My Leads
                </a>
                <a href="{{ route('sms.index') }}" class="text-center py-2.5 px-3 rounded-xl bg-indigo-600/20 hover:bg-indigo-600/30 text-xs font-semibold text-indigo-300 border border-indigo-500/30 transition">
                    SMS Inbox ({{ $unreadSmsCount }})
                </a>
            </div>
        </div>

        <!-- Recent Calls -->
        <div class="lg:col-span-2 bg-[#0F172A]/80 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-base font-bold text-white">My Recent Calls</h2>
                <a href="{{ route('dialer.logs') }}" class="text-xs font-semibold text-indigo-400 hover:text-indigo-300">View Full History →</a>
            </div>
            <div class="divide-y divide-slate-800/70">
                @forelse($recentCalls as $call)
                    <div class="px-6 py-3.5 flex items-center justify-between gap-4 hover:bg-slate-900/40">
                        <div>
                            <div class="text-sm font-semibold text-white">
                                {{ $call->contact?->company ?: ($call->contact?->full_name ?: $call->to_number) }}
                            </div>
                            <div class="text-xs text-slate-400 mt-0.5">
                                {{ $call->to_number }} • {{ $call->created_at->diffForHumans() }}
                                @if($call->notes)
                                    — <span class="text-slate-300">{{ \Illuminate\Support\Str::limit($call->notes, 60) }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-800 text-slate-300 border border-slate-700">
                                {{ ucfirst(str_replace('_', ' ', $call->disposition ?? $call->call_status)) }}
                            </span>
                            <span class="text-xs font-mono text-slate-400">{{ $call->duration_seconds }}s</span>
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-10 text-center text-sm text-slate-400">
                        No calls logged yet today. Open the Power Dialer to start calling your assigned leads.
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
