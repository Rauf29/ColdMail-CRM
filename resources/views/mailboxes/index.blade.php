@extends('layouts.app')

@section('content')
<div class="space-y-7" x-data="{
    signatureModalId: null,
    signatureText: '',
    mailboxEmail: '',
    webmailModalOpen: false
}">
    <!-- Header -->
    <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-[#111625] to-[#0c101c] p-6 sm:p-7 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10">
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white flex items-center space-x-2.5">
                <span>Outreach Mailboxes</span>
                <span class="text-[10px] px-2.5 py-0.5 rounded-full bg-indigo-500/15 border border-indigo-500/30 text-indigo-300 font-mono font-semibold">{{ $mailboxes->count() }} accounts</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Connect Gmail via OAuth or custom domain Webmail (cPanel, Titan, Hostinger SMTP/IMAP).</p>
        </div>

        <div class="relative z-10 flex items-center space-x-2.5 w-full sm:w-auto">
            <button type="button" @click="webmailModalOpen = true" class="w-full sm:w-auto bg-white/[0.04] hover:bg-white/[0.08] text-slate-200 border border-white/[0.08] font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 flex items-center justify-center space-x-1.5 shadow-sm">
                <svg class="w-4 h-4 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                </svg>
                <span>+ Connect Webmail</span>
            </button>

            <a href="{{ route('mailboxes.connect') }}" class="w-full sm:w-auto bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-500 hover:to-violet-500 text-white font-semibold px-4 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center justify-center space-x-2">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                <span>Connect Gmail</span>
            </a>
        </div>
    </div>

    @if($mailboxes->isEmpty())
        <div class="bg-slate-900/60 p-12 rounded-2xl border border-slate-800/80 text-center">
            <div class="w-12 h-12 rounded-2xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mx-auto mb-4 border border-indigo-500/20">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
            </div>
            <h3 class="text-base font-bold text-white">No Mailboxes Connected Yet</h3>
            <p class="text-slate-400 text-xs max-w-md mx-auto mt-1 mb-6">
                Connect your Gmail account using Google OAuth or connect your custom domain Webmail via SMTP/IMAP.
            </p>
            <div class="flex flex-wrap items-center justify-center gap-3">
                <button type="button" @click="webmailModalOpen = true" class="inline-flex items-center space-x-2 bg-slate-800 hover:bg-slate-750 text-slate-200 border border-slate-700 font-semibold px-5 py-2.5 rounded-xl text-xs transition duration-150 shadow-sm">
                    <span>Connect Custom Webmail</span>
                </button>
                <a href="{{ route('mailboxes.connect') }}" class="inline-flex items-center space-x-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2.5 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                    <span>Connect Gmail Account Now</span>
                </a>
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach($mailboxes as $mailbox)
                @php
                    $stats = $mailbox->todayStats();
                    $sentToday = $stats->total_sent;
                    $effectiveLimit = $mailbox->effective_daily_limit;
                    $percent = $effectiveLimit > 0 ? min(100, round(($sentToday / $effectiveLimit) * 100)) : 0;
                    $isWebmail = in_array($mailbox->provider, ['webmail', 'smtp']);
                @endphp
                <div class="bg-gradient-to-b from-[#111625]/90 to-[#0c101c]/90 rounded-2xl border border-white/[0.08] p-5 flex flex-col justify-between hover:border-indigo-500/35 transition-all duration-200 shadow-lg shadow-black/25">
                    <div>
                        <!-- Account Header -->
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center space-x-3 truncate">
                                <div class="w-9 h-9 rounded-xl {{ $isWebmail ? 'bg-sky-500/10 text-sky-400 border border-sky-500/20' : 'bg-red-500/10 text-red-400 border border-red-500/20' }} flex items-center justify-center shrink-0 font-bold text-xs">
                                    {{ $isWebmail ? 'W' : 'G' }}
                                </div>
                                <div class="truncate">
                                    <span class="font-bold text-white text-xs sm:text-sm block truncate" title="{{ $mailbox->email_address }}">
                                        {{ $mailbox->email_address }}
                                    </span>
                                    <span class="text-[10px] text-slate-500 font-mono uppercase tracking-wider">
                                        {{ $isWebmail ? 'Custom Webmail (SMTP)' : 'Gmail API OAuth' }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center space-x-1.5 shrink-0">
                                @if($mailbox->connection_status === 'connected')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                        <span>Active</span>
                                    </span>
                                @elseif($mailbox->connection_status === 'paused')
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-500/10 text-amber-300 border border-amber-500/20">
                                        <span>Paused</span>
                                    </span>
                                @else
                                    <div class="flex items-center space-x-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-500/15 text-rose-400 border border-rose-500/30">
                                            <span>Needs Re-auth</span>
                                        </span>
                                        @if($isWebmail)
                                            <button type="button" @click="webmailModalOpen = true" class="text-[10px] font-semibold text-rose-400 hover:text-rose-200 underline">Fix</button>
                                        @else
                                            <a href="{{ route('mailboxes.connect') }}" class="text-[10px] font-semibold text-rose-400 hover:text-rose-200 underline">Reconnect</a>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        <!-- Ramp Telemetry Card -->
                        <div class="mt-4 bg-slate-950/60 p-3.5 rounded-xl border border-slate-850">
                            <div class="flex justify-between items-center text-xs">
                                <span class="text-slate-400 font-medium">Ramp-Up Schedule</span>
                                <span class="font-semibold text-indigo-400 font-mono text-[11px]">Step {{ $mailbox->ramp_step }} ({{ $mailbox->daily_limit_current }}/day)</span>
                            </div>

                            <div class="flex justify-between items-center text-xs mt-2.5">
                                <span class="text-slate-400 font-medium">Today's Utilization</span>
                                <span class="font-mono text-white text-[11px]">{{ $sentToday }} / {{ $effectiveLimit }} sent</span>
                            </div>

                            <div class="w-full bg-slate-800 h-1.5 rounded-full mt-2 overflow-hidden">
                                <div class="bg-gradient-to-r from-indigo-500 to-violet-500 h-1.5 rounded-full transition-all duration-300" style="width: {{ $percent }}%"></div>
                            </div>

                            @php $healthScore = $mailbox->health_score; @endphp
                            <div class="flex justify-between items-center text-xs mt-2.5 pt-2 border-t border-slate-800/70">
                                <span class="text-slate-400 font-medium">Health Score</span>
                                <span class="font-mono font-bold text-[11px] {{ $healthScore >= 80 ? 'text-emerald-400' : ($healthScore >= 50 ? 'text-amber-400' : 'text-rose-400') }}">{{ $healthScore }}/100</span>
                            </div>
                        </div>

                        <!-- Custom Cap & Signature Trigger -->
                        <div class="mt-3.5 flex items-center justify-between gap-2">
                            <form action="{{ route('mailboxes.custom-cap', $mailbox) }}" method="POST" class="flex items-center space-x-1.5">
                                @csrf
                                <input type="number" name="custom_cap" min="5" max="100" placeholder="Cap" value="{{ $mailbox->custom_cap }}"
                                    class="w-16 bg-slate-950 border border-slate-850 rounded-lg px-2 py-1 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500 font-mono">
                                <button type="submit" class="text-xs bg-slate-800 hover:bg-slate-750 px-2 py-1 rounded-lg text-slate-300 hover:text-white transition font-medium border border-slate-700">
                                    Set Cap
                                </button>
                            </form>

                            <button type="button" @click="signatureModalId = {{ $mailbox->id }}; mailboxEmail = @js($mailbox->email_address); signatureText = @js($mailbox->signature ?? '')"
                                class="text-xs px-2.5 py-1 rounded-lg border {{ !empty($mailbox->signature) ? 'border-indigo-500/30 bg-indigo-500/10 text-indigo-400' : 'border-slate-800 bg-slate-950 text-slate-400' }} hover:text-white transition flex items-center space-x-1">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                </svg>
                                <span>{{ !empty($mailbox->signature) ? 'Signature Set' : '+ Signature' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Actions Footer -->
                    <div class="mt-5 pt-3.5 border-t border-slate-800/80 flex items-center justify-between text-xs">
                        <div class="flex items-center space-x-3 text-slate-400">
                            <form action="{{ route('mailboxes.test', $mailbox) }}" method="POST">
                                @csrf
                                <button type="submit" class="hover:text-white transition font-medium">Test</button>
                            </form>
                            <span>&bull;</span>
                            <button type="button" @click="checkMailboxDns({{ $mailbox->id }}, @js($mailbox->email_address))" class="text-emerald-400 hover:text-emerald-300 transition font-medium">DNS Health</button>
                            <span>&bull;</span>
                            <form action="{{ route('mailboxes.toggle-pause', $mailbox) }}" method="POST">
                                @csrf
                                <button type="submit" class="hover:text-white transition font-medium">
                                    {{ $mailbox->connection_status === 'paused' ? 'Resume' : 'Pause' }}
                                </button>
                            </form>
                        </div>

                        <form action="{{ route('mailboxes.destroy', $mailbox) }}" method="POST" onsubmit="return confirm('Disconnect this mailbox?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-rose-400 hover:text-rose-300 transition font-medium">Disconnect</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Connect Webmail Modal (Alpine.js) -->
    <div x-show="webmailModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm overflow-y-auto">
        <div @click.away="webmailModalOpen = false" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 sm:p-7 max-w-xl w-full shadow-2xl space-y-5 my-8">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-base font-bold text-white">Connect Custom Domain Webmail</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Use SMTP & IMAP credentials from your cPanel, Titan, or Hostinger account.</p>
                </div>
                <button type="button" @click="webmailModalOpen = false" class="text-slate-400 hover:text-white text-lg">&times;</button>
            </div>

            <form action="{{ route('mailboxes.webmail') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Email Address</label>
                        <input type="email" name="email_address" required placeholder="contact@yourdomain.com"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500 font-mono">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Sender Name (Optional)</label>
                        <input type="text" name="from_name" placeholder="John Doe"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    </div>
                </div>

                <!-- SMTP Section -->
                <div class="bg-slate-950/60 p-4 rounded-xl border border-slate-850 space-y-3">
                    <div class="text-xs font-bold text-indigo-400 flex items-center space-x-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                        </svg>
                        <span>Outbound SMTP Settings</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-[11px] text-slate-400 mb-1">SMTP Host</label>
                            <input type="text" name="smtp_host" required placeholder="smtp.hostinger.com or mail.domain.com"
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Port</label>
                            <input type="number" name="smtp_port" value="465" required
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">Encryption</label>
                            <select name="smtp_encryption" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white">
                                <option value="ssl" selected>SSL / SMTPS</option>
                                <option value="tls">STARTTLS</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">SMTP Username</label>
                            <input type="text" name="smtp_username" required placeholder="Full email address"
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-400 mb-1">SMTP Password</label>
                            <input type="password" name="smtp_password" required placeholder="••••••••"
                                class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white font-mono">
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="button" @click="webmailModalOpen = false" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">
                        Connect Webmail
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Signature Modal (Alpine.js) -->
    <div x-show="signatureModalId !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="signatureModalId = null" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-lg w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">Custom Email Signature</h3>
                <p class="text-xs text-slate-400 mt-0.5">Appended to outbound emails sent from <span class="text-indigo-400 font-mono" x-text="mailboxEmail"></span>.</p>
            </div>

            <form :action="'{{ url('/mailboxes') }}/' + signatureModalId + '/signature'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Signature Body (Plain text or HTML)</label>
                    <textarea name="signature" rows="5" x-model="signatureText" placeholder="Best regards,&#10;John Doe&#10;Head of Partnerships | Company Inc.&#10;Phone: +1 234 567 890"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono transition"></textarea>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <button type="button" @click="signatureModalId = null" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30">Save Signature</button>
                </div>
            </form>
        </div>
    </div>

    <!-- DNS Health Result Modal -->
    <div id="dnsHealthModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-white">Domain DNS & Spam Health</h3>
                    <p id="dnsModalEmail" class="text-xs text-indigo-400 font-mono mt-0.5"></p>
                </div>
                <button type="button" onclick="document.getElementById('dnsHealthModal').classList.add('hidden')" class="text-slate-400 hover:text-white">&times;</button>
            </div>
            <div id="dnsModalBody" class="space-y-2.5 text-xs">
                <p class="text-slate-400">Checking MX, SPF, and DMARC records...</p>
            </div>
            <div class="flex justify-end pt-2">
                <button type="button" onclick="document.getElementById('dnsHealthModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-800 text-xs font-semibold text-white">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
async function checkMailboxDns(mailboxId, email) {
    const modal = document.getElementById('dnsHealthModal');
    const body = document.getElementById('dnsModalBody');
    document.getElementById('dnsModalEmail').textContent = email;
    body.innerHTML = '<p class="text-slate-400 animate-pulse">Querying live DNS records (MX, SPF, DMARC)...</p>';
    modal.classList.remove('hidden');

    try {
        const res = await fetch(`{{ url('/mailboxes') }}/${mailboxId}/check-dns`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        });
        const data = await res.json();
        const row = (label, item) => `
            <div class="p-3 rounded-xl bg-slate-950 border ${item.passed ? 'border-emerald-500/30' : 'border-rose-500/30'}">
                <div class="flex items-center justify-between font-bold">
                    <span class="text-white">${label}</span>
                    <span class="${item.passed ? 'text-emerald-400' : 'text-rose-400'}">${item.passed ? '✅ PASS' : '❌ MISSING'}</span>
                </div>
                <p class="text-[11px] text-slate-400 font-mono mt-1 break-all">${item.detail}</p>
            </div>`;
        body.innerHTML = `
            <div class="text-xs font-bold text-slate-300 mb-1">Domain: <span class="text-indigo-400 font-mono">${data.domain}</span> (Score: ${data.score}/100)</div>
            ${row('MX Record (Mail Routing)', data.mx)}
            ${row('SPF Record (Sender Auth)', data.spf)}
            ${row('DMARC Policy (Anti-Spoofing)', data.dmarc)}
        `;
    } catch (e) {
        body.innerHTML = '<p class="text-rose-400">Failed to check DNS records.</p>';
    }
}
</script>
@endsection
