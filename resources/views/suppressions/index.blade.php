@extends('layouts.app')

@section('content')
<div class="space-y-7">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white flex items-center space-x-2">
                <span>Suppression & Compliance Blocklist</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Unsubscribed, hard-bounced, and manually blocked contacts permanently excluded from all campaigns.</p>
        </div>
    </div>

    <!-- Add manual block card -->
    <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm">
        <h2 class="text-sm font-bold text-white mb-1.5 flex items-center space-x-2">
            <svg class="w-4 h-4 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
            </svg>
            <span>Manually Block an Email Address</span>
        </h2>
        <p class="text-xs text-slate-400 mb-4">Any address added here will be immediately dropped from all ongoing and future outreach sequences.</p>

        <form action="{{ route('suppressions.store') }}" method="POST" class="flex flex-col sm:flex-row gap-3">
            @csrf
            <input type="email" name="email" required placeholder="lead@targetdomain.com"
                class="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition">

            <select name="reason" class="bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition">
                <option value="manual">Manual Suppression</option>
                <option value="unsubscribed">Unsubscribed</option>
                <option value="hard_bounce">Hard Bounce</option>
                <option value="complaint">Complaint</option>
            </select>

            <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                Add to Blocklist
            </button>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-slate-900/60 rounded-2xl border border-slate-800/80 overflow-hidden shadow-sm">
        <div class="p-5 sm:p-6 border-b border-slate-800/80">
            <h2 class="font-bold text-white text-base tracking-tight">Blocked Email Addresses ({{ $suppressions->total() }})</h2>
            <p class="text-xs text-slate-400 mt-0.5">Automated filters prevent any outbound email dispatch to these addresses.</p>
        </div>

        @if($suppressions->isEmpty())
            <div class="p-10 text-center text-slate-400 text-xs">
                Blocklist is clean. No suppressed contacts found.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-950/60 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-slate-800/80">
                        <tr>
                            <th class="px-6 py-3.5">Email Address</th>
                            <th class="px-6 py-3.5">Suppression Reason</th>
                            <th class="px-6 py-3.5">Origin Source</th>
                            <th class="px-6 py-3.5">Blocked Date</th>
                            <th class="px-6 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 text-xs">
                        @foreach($suppressions as $item)
                            <tr class="hover:bg-slate-850/50 transition duration-150">
                                <td class="px-6 py-4 font-medium text-white font-mono">{{ $item->email_normalized }}</td>
                                <td class="px-6 py-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-500/10 text-rose-400 border border-rose-500/20">
                                        {{ ucfirst($item->reason) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-slate-400 font-mono text-[11px]">{{ $item->source ?: 'system' }}</td>
                                <td class="px-6 py-4 text-slate-400 text-[11px]">{{ $item->created_at->format('M d, Y') }}</td>
                                <td class="px-6 py-4 text-right">
                                    <form action="{{ route('suppressions.destroy', $item) }}" method="POST" onsubmit="return confirm('Remove this email from blocklist?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-slate-400 hover:text-white transition font-medium">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-800/80">
                {{ $suppressions->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
