@extends('layouts.app')

@section('content')
<div class="space-y-7">
    <!-- Header -->
    <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-[#111625] to-[#0c101c] p-6 sm:p-7 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10">
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white flex items-center space-x-2.5">
                <span>Outreach Campaigns</span>
                <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 font-mono font-semibold">{{ $campaigns->total() }} total</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Create multi-step sequences with 1-to-1 AI personalization, Spintax, and same-thread automated follow-ups.</p>
        </div>

        <a href="{{ route('campaigns.create') }}" class="relative z-10 w-full sm:w-auto bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500 text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center justify-center space-x-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            <span>New Campaign</span>
        </a>
    </div>

    @if($campaigns->isEmpty())
        <div class="bg-slate-900/60 p-12 rounded-2xl border border-slate-800/80 text-center">
            <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mx-auto mb-4 border border-indigo-500/20">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.59 14.37a6 6 0 01-5.84 7.38v-4.8m5.84-2.58a14.98 14.98 0 006.16-12.12A14.98 14.98 0 009.631 8.41m5.96 5.96a14.926 14.926 0 01-5.841 2.58m-.119-8.54a6 6 0 00-7.381 5.84h4.8m2.58-5.84a14.927 14.927 0 00-2.58 5.84m2.699 2.7c-.103.021-.207.041-.311.06a15.09 15.09 0 01-2.448-2.448 14.9 14.9 0 01.06-.312m-2.24 2.39a4.493 4.493 0 00-1.757 4.306 4.493 4.493 0 004.306-1.758M16.5 9a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z" />
                </svg>
            </div>
            <h3 class="text-base font-bold text-white">No Campaigns Created Yet</h3>
            <p class="text-slate-400 text-xs max-w-md mx-auto mt-1 mb-6">
                Start your first cold outreach campaign with Step 1 and automated follow-ups to connect with prospective clients.
            </p>
            <a href="{{ route('campaigns.create') }}" class="inline-flex items-center space-x-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Create First Campaign</span>
            </a>
        </div>
    @else
        <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 rounded-2xl border border-white/[0.08] overflow-hidden shadow-xl shadow-black/30">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-black/30 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-white/[0.06]">
                        <tr>
                            <th class="px-6 py-3.5">Campaign Name</th>
                            <th class="px-6 py-3.5">Status</th>
                            <th class="px-6 py-3.5">Mailbox Pool</th>
                            <th class="px-6 py-3.5">Target Leads</th>
                            <th class="px-6 py-3.5">Sequences</th>
                            <th class="px-6 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05] text-xs">
                        @foreach($campaigns as $campaign)
                            <tr class="hover:bg-white/[0.03] transition-colors duration-150">
                                <td class="px-6 py-4 font-semibold text-white">
                                    <div class="flex items-center space-x-2">
                                        <a href="{{ route('campaigns.show', $campaign) }}" class="hover:text-indigo-400 transition font-bold">{{ $campaign->name }}</a>
                                        @if($campaign->is_ai_personalized)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-violet-500/15 text-violet-300 border border-violet-500/30">
                                                ⚡ 1-to-1 AI
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono font-medium bg-slate-800 text-slate-400 border border-slate-700/60">
                                                Standard
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ $campaign->status === 'running' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">
                                        @if($campaign->status === 'running')
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        @endif
                                        {{ ucfirst($campaign->status) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-300 font-mono">
                                    {{ $campaign->mailboxes->count() }} sender(s)
                                </td>
                                <td class="px-6 py-4 text-slate-300 font-mono">
                                    {{ $campaign->recipients_count }} leads
                                </td>
                                <td class="px-6 py-4 text-slate-400">
                                    {{ $campaign->steps->count() }} steps
                                </td>
                                <td class="px-6 py-4 text-right space-x-1.5 whitespace-nowrap">
                                    <form action="{{ route('campaigns.toggle', $campaign) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg border border-slate-700 hover:border-slate-600 bg-slate-900 hover:bg-slate-850 text-slate-200 transition font-medium">
                                            {{ $campaign->status === 'running' ? 'Pause' : 'Start' }}
                                        </button>
                                    </form>
                                    <a href="{{ route('campaigns.show', $campaign) }}" class="px-2.5 py-1.5 rounded-lg bg-indigo-600/10 border border-indigo-500/30 text-indigo-400 hover:bg-indigo-600 hover:text-white transition font-medium">View</a>
                                    <a href="{{ route('campaigns.edit', $campaign) }}" class="px-2.5 py-1.5 rounded-lg border border-slate-750 bg-slate-900 hover:bg-slate-850 text-slate-300 hover:text-white transition font-medium">Edit</a>
                                    <form action="{{ route('campaigns.destroy', $campaign) }}" method="POST" class="inline" onsubmit="return confirm('⚠️ Are you sure you want to permanently delete this campaign: \'{{ addslashes($campaign->name) }}\'?\n\nThis will permanently delete:\n• All enrolled leads and sending queue\n• All generated AI personalization drafts\n• Analytics, open rates & sending history\n\nThis action cannot be undone!')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2 py-1.5 rounded-lg border border-rose-500/30 bg-rose-500/10 text-rose-400 hover:bg-rose-600 hover:text-white transition font-medium" title="Delete Campaign">&times;</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-slate-800/80">
                {{ $campaigns->links() }}
            </div>
        </div>
    @endif
</div>
@endsection
