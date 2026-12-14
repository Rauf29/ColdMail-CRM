@extends('layouts.app')

@section('content')
<div class="space-y-7">
    <!-- Header with Emergency Kill Switch -->
    <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-[#111625] to-[#0c101c] p-6 sm:p-7 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10">
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white flex items-center space-x-2.5">
                <span>Outreach Overview</span>
                <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">Live Telemetry</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Multi-channel cold email campaigns & power dialer engine telemetry.</p>
        </div>

        <div class="relative z-10 flex flex-wrap items-center gap-2.5 w-full sm:w-auto">
            <form action="{{ route('system.clear-cache') }}" method="POST" class="w-full sm:w-auto">
                @csrf
                <button type="submit" title="1-Click Flush Application Cache, Config & Views" class="w-full sm:w-auto bg-white/[0.04] hover:bg-amber-950/40 text-slate-300 hover:text-amber-300 font-semibold px-3.5 py-2.5 rounded-xl text-xs transition duration-150 border border-white/[0.08] hover:border-amber-500/40 flex items-center justify-center space-x-1.5">
                    <svg class="w-3.5 h-3.5 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                    </svg>
                    <span>Clear Cache</span>
                </button>
            </form>

            <form action="{{ route('dashboard.kill-switch') }}" method="POST" class="w-full sm:w-auto">
                @csrf
                @if($killSwitchActive)
                    <button type="submit" class="w-full sm:w-auto bg-rose-600 hover:bg-rose-500 text-white font-bold px-4 py-2.5 rounded-xl text-xs transition duration-150 animate-pulse flex items-center justify-center space-x-2 shadow-lg shadow-rose-900/40">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                        </svg>
                        <span>KILL SWITCH ACTIVE (RESUME)</span>
                    </button>
                @else
                    <button type="submit" class="w-full sm:w-auto bg-white/[0.04] hover:bg-rose-950/40 text-slate-300 hover:text-rose-300 font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 border border-white/[0.08] hover:border-rose-500/40 flex items-center justify-center space-x-2">
                        <svg class="w-4 h-4 text-slate-400 group-hover:text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <span>Emergency Kill Switch</span>
                    </button>
                @endif
            </form>

            <a href="{{ route('campaigns.create') }}" class="w-full sm:w-auto bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500 text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center justify-center space-x-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>New Campaign</span>
            </a>
        </div>
    </div>

    <!-- Mailbox Attention Banner (if warning accounts exist) -->
    @if($mailboxWarnings->isNotEmpty())
        <div class="bg-amber-950/25 border border-amber-500/30 p-4 sm:p-5 rounded-2xl backdrop-blur-md shadow-sm">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center space-x-2 text-amber-400 font-bold text-xs uppercase tracking-wider">
                    <svg class="w-4 h-4 text-amber-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <span>{{ $mailboxWarnings->count() }} Mailbox(es) Require Attention / Re-authentication</span>
                </div>
                <a href="{{ route('mailboxes.index') }}" class="text-xs font-semibold text-amber-400 hover:text-amber-200 underline">
                    Manage Mailboxes &rarr;
                </a>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5 text-xs">
                @foreach($mailboxWarnings as $warning)
                    <div class="bg-slate-900/90 p-3 rounded-xl border border-amber-500/20 flex items-center justify-between">
                        <span class="font-medium text-slate-200 truncate mr-2">{{ $warning->email_address }}</span>
                        <div class="flex items-center space-x-1.5 shrink-0">
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-rose-500/15 text-rose-300 border border-rose-500/30">
                                {{ ucwords(str_replace('_', ' ', $warning->connection_status)) }}
                            </span>
                            @if(in_array($warning->provider, ['webmail', 'smtp']))
                                <a href="{{ route('mailboxes.index') }}" class="text-[10px] font-semibold text-amber-400 hover:text-white underline">Fix</a>
                            @else
                                <a href="{{ route('mailboxes.connect') }}" class="text-[10px] font-semibold text-amber-400 hover:text-white underline">Re-auth</a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Key Metrics Telemetry -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <!-- Sent Today -->
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-5 rounded-2xl border border-white/[0.08] hover:border-indigo-500/40 transition-all duration-300 shadow-lg shadow-black/20 group relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Sent Today</span>
                <div class="w-7 h-7 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center border border-indigo-500/20">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                </div>
            </div>
            <div class="flex items-baseline space-x-2 mt-3">
                <span class="text-3xl font-extrabold text-white tracking-tight font-mono">{{ $totalSentToday }}</span>
                <span class="text-xs text-slate-500 font-mono">/ {{ $totalDailyQuota }} cap</span>
            </div>
            <div class="w-full bg-slate-800/80 h-1.5 rounded-full mt-3 overflow-hidden">
                @php
                    $percent = $totalDailyQuota > 0 ? min(100, round(($totalSentToday / $totalDailyQuota) * 100)) : 0;
                @endphp
                <div class="bg-gradient-to-r from-indigo-500 to-violet-500 h-1.5 rounded-full" style="width: {{ $percent }}%"></div>
            </div>
        </div>

        <!-- Remaining Quota -->
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-5 rounded-2xl border border-white/[0.08] hover:border-emerald-500/40 transition-all duration-300 shadow-lg shadow-black/20 group relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Remaining Quota</span>
                <div class="w-7 h-7 rounded-lg bg-emerald-500/10 text-emerald-400 flex items-center justify-center border border-emerald-500/20">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
            </div>
            <div class="flex items-baseline space-x-2 mt-3">
                <span class="text-3xl font-extrabold text-emerald-400 tracking-tight font-mono">{{ $remainingQuotaToday }}</span>
                <span class="text-xs text-slate-500 font-mono">available</span>
            </div>
            <p class="text-xs text-slate-500 mt-3">{{ $activeMailboxes->count() }} active connected sender accounts</p>
        </div>

        <!-- Replies Today -->
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-5 rounded-2xl border border-white/[0.08] hover:border-sky-500/40 transition-all duration-300 shadow-lg shadow-black/20 group relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Replies Today</span>
                <div class="w-7 h-7 rounded-lg bg-sky-500/10 text-sky-400 flex items-center justify-center border border-sky-500/20">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                </div>
            </div>
            <div class="flex items-baseline space-x-2 mt-3">
                <span class="text-3xl font-extrabold text-sky-400 tracking-tight font-mono">{{ $repliesTodayCount }}</span>
                <span class="text-xs text-slate-500 font-mono">hot responses</span>
            </div>
            <a href="{{ route('replies.index') }}" class="text-xs text-indigo-400 hover:text-indigo-300 mt-3 inline-flex items-center space-x-1 font-medium transition">
                <span>View in Replies Feed</span>
                <span>&rarr;</span>
            </a>
        </div>

        <!-- Bounce Rate -->
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-5 rounded-2xl border border-white/[0.08] hover:border-slate-700 transition-all duration-300 shadow-lg shadow-black/20 group relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Bounce Health</span>
                <div class="w-7 h-7 rounded-lg {{ $bounceRate > 3.0 ? 'bg-rose-500/10 text-rose-400 border border-rose-500/20' : 'bg-slate-800 text-slate-400 border border-slate-700' }} flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                    </svg>
                </div>
            </div>
            <div class="flex items-baseline space-x-2 mt-3">
                <span class="text-3xl font-extrabold {{ $bounceRate > 3.0 ? 'text-rose-400' : 'text-slate-100' }} tracking-tight font-mono">{{ $bounceRate }}%</span>
                <span class="text-xs text-slate-500 font-mono">threshold: &lt;4%</span>
            </div>
            <p class="text-xs text-slate-500 mt-3">
                @if($bounceRate > 3.0)
                    <span class="text-amber-400 font-medium">⚠️ Approaching safety limit</span>
                @else
                    <span class="text-emerald-400 font-medium">✅ Reputation healthy</span>
                @endif
            </p>
        </div>
    </div>

    <!-- Cold Calling Live Pulse Strip -->
    <div class="bg-gradient-to-r from-[#111625] via-[#0e1320] to-[#090d16] p-4 sm:p-5 rounded-2xl border border-white/[0.08] shadow-lg shadow-black/30 flex flex-col md:flex-row md:items-center justify-between gap-4 relative overflow-hidden">
        <div class="flex items-center space-x-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-600 via-teal-500 to-cyan-500 flex items-center justify-center text-white shadow-md shadow-emerald-500/20 text-base shrink-0">
                📞
            </div>
            <div>
                <div class="flex items-center space-x-2">
                    <h3 class="text-sm font-bold text-white">Cold Calling & Power Dialer Pulse</h3>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                        Live WebRTC
                    </span>
                </div>
                <p class="text-xs text-slate-400 mt-0.5">Real-time telephone calling telemetry and connected time.</p>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 flex-1 max-w-xl">
            <div class="bg-black/40 px-3 py-2 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase font-bold text-slate-500 block">Calls Today</span>
                <span class="text-base font-bold text-white font-mono">{{ $callsTodayCount }}</span>
            </div>
            <div class="bg-black/40 px-3 py-2 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase font-bold text-slate-500 block">Connected</span>
                <span class="text-base font-bold text-emerald-400 font-mono">{{ $connectedCallsTodayCount }}</span>
            </div>
            <div class="bg-black/40 px-3 py-2 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase font-bold text-slate-500 block">Talk Time</span>
                <span class="text-base font-bold text-indigo-400 font-mono">{{ $talkTimeTodayMinutes }}m</span>
            </div>
            <div class="bg-black/40 px-3 py-2 rounded-xl border border-white/[0.06]">
                <span class="text-[10px] uppercase font-bold text-slate-500 block">Interested</span>
                <span class="text-base font-bold text-amber-400 font-mono">{{ $interestedCallsTodayCount }}</span>
            </div>
        </div>

        <a href="{{ route('dialer.index') }}" class="px-3.5 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white rounded-xl text-xs font-bold transition flex items-center justify-center space-x-1.5 shrink-0 shadow-lg shadow-emerald-950/40">
            <span>Open Dialer</span>
            <span>&rarr;</span>
        </a>
    </div>

    <!-- 7/30 Days Sending & Calling Activity Chart & Conversion KPI -->
    <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 p-6 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/30 space-y-5 relative">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-white/[0.06] pb-4">
            <div>
                <h2 class="text-base font-bold text-white">Multi-Channel Outreach & Calling Activity (Last {{ $range }} Days)</h2>
                <p class="text-xs text-slate-400 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span>Emails: <strong class="text-white">{{ $periodTotalSent }}</strong></span> &bull;
                    <span>Replies: <strong class="text-emerald-400">{{ $periodTotalReplied }} ({{ $periodReplyRate }}%)</strong></span> &bull;
                    <span>Calls Placed: <strong class="text-cyan-400">{{ $periodTotalCalls }}</strong></span> &bull;
                    <span>Connected Calls: <strong class="text-amber-400">{{ $periodTotalConnected }} ({{ $periodConnectionRate }}%)</strong></span> &bull;
                    <span>Talk Time: <strong class="text-indigo-400">{{ $periodTotalTalkTimeMinutes }} min</strong></span>
                    @if($unreadRepliesCount > 0)
                        &bull; <a href="{{ route('replies.index', ['status' => 'unread']) }}" class="text-amber-400 hover:text-amber-300 font-semibold inline-flex items-center gap-1 transition"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span> {{ $unreadRepliesCount }} unread {{ \Illuminate\Support\Str::plural('reply', $unreadRepliesCount) }}</a>
                    @endif
                </p>
            </div>
            <div class="flex items-center space-x-1 bg-black/40 p-1 rounded-xl border border-white/[0.08] w-fit shrink-0">
                <a href="{{ route('dashboard', ['range' => 7]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $range === 7 ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">7 Days</a>
                <a href="{{ route('dashboard', ['range' => 30]) }}" class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $range === 30 ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white' }}">30 Days</a>
            </div>
        </div>
        <div class="h-64 w-full">
            <canvas id="outreachActivityChart"></canvas>
        </div>

        <!-- Call Dispositions Quick Breakdown -->
        <div class="pt-4 border-t border-white/[0.06]">
            <span class="text-[11px] uppercase font-bold text-slate-400 tracking-wider block mb-2.5">Call Dispositions Breakdown (Period Total: {{ $periodTotalCalls }} calls)</span>
            <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2">
                <div class="bg-black/40 p-2.5 rounded-xl border border-emerald-500/25 text-center hover:border-emerald-500/40 transition">
                    <span class="text-[10px] text-emerald-400 font-semibold block">⭐ Interested</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['interested'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-cyan-500/25 text-center hover:border-cyan-500/40 transition">
                    <span class="text-[10px] text-cyan-400 font-semibold block">📞 Connected</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['connected'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-sky-500/25 text-center hover:border-sky-500/40 transition">
                    <span class="text-[10px] text-sky-400 font-semibold block">📅 Callback</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['callback'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-indigo-500/25 text-center hover:border-indigo-500/40 transition">
                    <span class="text-[10px] text-indigo-400 font-semibold block">📼 Voicemail</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['left_voicemail'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-amber-500/25 text-center hover:border-amber-500/40 transition">
                    <span class="text-[10px] text-amber-400 font-semibold block">🛡️ Gatekeeper</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['gatekeeper'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-white/[0.08] text-center hover:border-white/[0.15] transition">
                    <span class="text-[10px] text-slate-400 font-semibold block">📵 No Answer</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['no_answer'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-rose-500/25 text-center hover:border-rose-500/40 transition">
                    <span class="text-[10px] text-rose-400 font-semibold block">✖️ Not Interested</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['not_interested'] ?? 0 }}</span>
                </div>
                <div class="bg-black/40 p-2.5 rounded-xl border border-red-500/30 text-center hover:border-red-500/50 transition">
                    <span class="text-[10px] text-red-400 font-semibold block">🚫 DNC Suppressed</span>
                    <span class="text-sm font-bold text-white font-mono">{{ $callDispositionsBreakdown['dnc'] ?? 0 }}</span>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const ctx = document.getElementById('outreachActivityChart');
            if (!ctx || typeof Chart === 'undefined') return;
            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: @json($dailyLabels),
                    datasets: [
                        { label: 'Emails Sent', data: @json($dailySent), backgroundColor: 'rgba(99, 102, 241, 0.75)', borderRadius: 4 },
                        { label: 'Human Replies', data: @json($dailyReplied), backgroundColor: 'rgba(16, 185, 129, 0.85)', borderRadius: 4 },
                        { label: 'Calls Placed', data: @json($dailyCallsPlaced), backgroundColor: 'rgba(6, 182, 212, 0.85)', borderRadius: 4 },
                        { label: 'Connected Calls', data: @json($dailyCallsConnected), backgroundColor: 'rgba(245, 158, 11, 0.85)', borderRadius: 4 },
                        { label: 'Bounced', data: @json($dailyBounced), backgroundColor: 'rgba(244, 63, 94, 0.8)', borderRadius: 4 }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            labels: {
                                color: '#94a3b8',
                                font: { size: 11, weight: '500' }
                            }
                        }
                    },
                    scales: {
                        x: { ticks: { color: '#64748b', font: { size: 10 } }, grid: { color: 'rgba(30,41,59,0.5)' } },
                        y: { beginAtZero: true, ticks: { color: '#64748b', precision: 0, font: { size: 10 } }, grid: { color: 'rgba(30,41,59,0.5)' } }
                    }
                }
            });
        });
    </script>

    <!-- Active Campaigns Table -->
    <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 rounded-2xl border border-white/[0.08] overflow-hidden shadow-xl shadow-black/30">
        <div class="p-5 sm:p-6 border-b border-white/[0.06] flex items-center justify-between">
            <div>
                <h2 class="font-bold text-white text-base tracking-tight">Active Outreach Campaigns</h2>
                <p class="text-xs text-slate-400 mt-0.5">Real-time progress and delivery state.</p>
            </div>
            <a href="{{ route('campaigns.index') }}" class="text-xs text-indigo-400 hover:text-indigo-300 font-semibold transition">
                View All &rarr;
            </a>
        </div>

        @if($campaigns->isEmpty())
            <div class="p-12 text-center text-slate-400 text-sm">
                <div class="w-10 h-10 rounded-xl bg-white/[0.04] border border-white/[0.06] flex items-center justify-center mx-auto text-slate-500 mb-3">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4" />
                    </svg>
                </div>
                <h3 class="text-sm font-semibold text-white">No campaigns active</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto mt-1 mb-4">Create your first multi-step outreach sequence to start sending.</p>
                <a href="{{ route('campaigns.create') }}" class="inline-flex items-center text-xs font-semibold px-4 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500 text-white shadow-lg shadow-indigo-600/30 transition">
                    + Create Campaign
                </a>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-black/50 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-white/[0.06]">
                        <tr>
                            <th class="px-6 py-3.5">Campaign Name</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5">Enrolled Leads</th>
                            <th class="px-6 py-3.5">Sequences</th>
                            <th class="px-6 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 text-xs">
                        @foreach($campaigns as $campaign)
                            <tr class="hover:bg-slate-850/50 transition duration-150">
                                <td class="px-6 py-4 font-semibold text-white">
                                    <a href="{{ route('campaigns.show', $campaign) }}" class="hover:text-indigo-400 transition">{{ $campaign->name }}</a>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $campaign->status === 'running' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">
                                        @if($campaign->status === 'running')
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        @endif
                                        {{ ucfirst($campaign->status) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-300 font-mono">{{ $campaign->recipients_count }}</td>
                                <td class="px-6 py-4 text-slate-400">{{ $campaign->steps_count }} steps</td>
                                <td class="px-6 py-4 text-right">
                                    <form action="{{ route('campaigns.toggle', $campaign) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="text-xs px-3 py-1.5 rounded-lg border border-slate-700 hover:border-slate-600 bg-slate-900 hover:bg-slate-850 text-slate-200 transition font-medium">
                                            {{ $campaign->status === 'running' ? 'Pause' : 'Resume' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    @if(isset($teamMembers) && $teamMembers->isNotEmpty())
        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
            <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-white">Team Calling Overview (Today)</h2>
                    <p class="text-xs text-slate-400">Live calling & lead assignment summary across Admin and Agents.</p>
                </div>
                <a href="{{ route('users.index') }}" class="text-xs font-semibold text-indigo-400 hover:text-indigo-300">Manage Team & Numbers →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-800 text-[11px] uppercase tracking-wider text-slate-400">
                            <th class="px-6 py-3">Member</th>
                            <th class="px-6 py-3">Twilio Number</th>
                            <th class="px-6 py-3">Assigned Leads</th>
                            <th class="px-6 py-3">Calls Today</th>
                            <th class="px-6 py-3">Interested Today</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/70 text-sm">
                        @foreach($teamMembers as $tm)
                            <tr class="hover:bg-slate-900/40">
                                <td class="px-6 py-3.5 font-semibold text-white">
                                    {{ $tm->name }}
                                    <span class="ml-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $tm->isAdmin() ? 'bg-indigo-500/20 text-indigo-300' : 'bg-slate-800 text-slate-300' }}">
                                        {{ $tm->isAdmin() ? 'Admin' : 'Agent' }}
                                    </span>
                                </td>
                                <td class="px-6 py-3.5 font-mono text-xs text-emerald-300">{{ $tm->twilio_phone_number ?: 'System Default' }}</td>
                                <td class="px-6 py-3.5 text-slate-300 font-mono">{{ $tm->assigned_contacts_count }}</td>
                                <td class="px-6 py-3.5 text-white font-mono font-bold">{{ $tm->calls_today_count }}</td>
                                <td class="px-6 py-3.5 text-emerald-400 font-mono font-bold">{{ $tm->interested_today_count }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
