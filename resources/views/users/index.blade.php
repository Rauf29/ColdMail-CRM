@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider rounded-full bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">
                    Admin Console
                </span>
                <h1 class="text-2xl font-bold text-white tracking-tight">Team & Twilio Numbers</h1>
            </div>
            <p class="text-sm text-slate-400 mt-1">
                Create calling agents, assign dedicated Twilio phone numbers, and monitor team calling activity.
            </p>
        </div>

        <form method="POST" action="{{ route('users.sync-twilio-numbers') }}">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-semibold bg-indigo-600 hover:bg-indigo-500 text-white shadow-lg shadow-indigo-500/20 transition cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                Sync & Auto-Configure Twilio Numbers
            </button>
        </form>
    </div>

    @if($twilioError)
        <div class="p-4 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-200 text-sm flex items-start gap-3">
            <svg class="w-5 h-5 text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>
                <p class="font-semibold">Twilio API Notice</p>
                <p class="text-xs text-amber-300/80 mt-0.5">{{ $twilioError }} — You can still enter a purchased Twilio number manually (+1XXXXXXXXXX) when creating or editing an agent.</p>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Create Agent Card -->
        <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-6 shadow-xl">
            <h2 class="text-base font-bold text-white flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                Add Team Member
            </h2>
            <p class="text-xs text-slate-400 mt-1 mb-5">
                Agents get their own Dashboard, Contacts, Power Dialer, Call Logs, and SMS Inbox.
            </p>

            <form method="POST" action="{{ route('users.store') }}" autocomplete="off" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Full Name</label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Rahim Ahmed" autocomplete="off"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Login Email</label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="rahim@company.com" autocomplete="new-email"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Password (min 6 chars)</label>
                    <input type="password" name="password" required minlength="6" placeholder="••••••••" autocomplete="new-password"
                        class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Role</label>
                        <select name="role" class="w-full px-3 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white focus:outline-none focus:border-indigo-500">
                            <option value="agent" {{ old('role') === 'agent' ? 'selected' : '' }}>Agent (Call & SMS)</option>
                            <option value="admin" {{ old('role') === 'admin' ? 'selected' : '' }}>Admin (Full Access)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Timezone</label>
                        <select name="timezone" class="w-full px-3 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white focus:outline-none focus:border-indigo-500">
                            @foreach($timezones as $tzKey => $tzLabel)
                                <option value="{{ $tzKey }}" {{ old('timezone', 'Asia/Dhaka') === $tzKey ? 'selected' : '' }}>{{ $tzLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Assign Twilio Number</label>
                    @if(count($twilioNumbers) > 0)
                        <select name="twilio_phone_number" class="w-full px-3 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white focus:outline-none focus:border-indigo-500">
                            <option value="">-- Fallback to System Default --</option>
                            @foreach($twilioNumbers as $pn)
                                @php
                                    $digits = preg_replace('/[^\d]/', '', $pn['phone_number']);
                                    if (strlen($digits) > 10 && str_starts_with($digits, '1')) {
                                        $digits = substr($digits, -10);
                                    }
                                    $owner = $numberAssignments[$digits] ?? null;
                                @endphp
                                <option value="{{ $pn['phone_number'] }}" {{ old('twilio_phone_number') === $pn['phone_number'] ? 'selected' : '' }} {{ $owner ? 'disabled' : '' }}>
                                    {{ $pn['phone_number'] }}
                                    @if($owner)
                                        — Assigned to: {{ $owner->name }} ({{ $owner->isAdmin() ? 'Admin' : 'Agent' }})
                                    @else
                                        — Available
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    @else
                        <input type="text" name="twilio_phone_number" value="{{ old('twilio_phone_number') }}" placeholder="+15551234567"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-slate-900/90 border border-slate-700 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
                    @endif
                    <p class="text-[11px] text-slate-500 mt-1">Each agent should have their own dedicated Twilio number for simultaneous calls & isolated SMS inbox.</p>
                </div>

                <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold shadow-lg shadow-emerald-500/20 transition cursor-pointer">
                    Create Team Member
                </button>
            </form>
        </div>

        <!-- Team Members + Twilio Pool -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Twilio Number Pool Overview -->
            <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl p-6 shadow-xl">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-base font-bold text-white">Twilio Number Pool ({{ count($twilioNumbers) }})</h2>
                        <p class="text-xs text-slate-400">Numbers purchased in your Twilio account and who currently owns them.</p>
                    </div>
                    @if($globalCallerId)
                        <span class="px-2.5 py-1 rounded-lg bg-slate-800 border border-slate-700 text-xs text-slate-300 font-mono">
                            Default: {{ $globalCallerId }}
                        </span>
                    @endif
                </div>

                @if(count($twilioNumbers) > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($twilioNumbers as $pn)
                            @php
                                $digits = preg_replace('/[^\d]/', '', $pn['phone_number']);
                                if (strlen($digits) > 10 && str_starts_with($digits, '1')) {
                                    $digits = substr($digits, -10);
                                }
                                $owner = $numberAssignments[$digits] ?? null;
                            @endphp
                            <div class="p-3.5 rounded-xl border {{ $owner ? 'bg-slate-900/70 border-slate-700/80' : 'bg-emerald-500/5 border-emerald-500/30' }} flex items-center justify-between gap-3">
                                <div>
                                    <div class="text-sm font-mono font-bold text-white">{{ $pn['phone_number'] }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $pn['friendly_name'] ?? 'Twilio Number' }}</div>
                                </div>
                                @if($owner)
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 whitespace-nowrap">
                                        {{ $owner->name }} {{ $owner->id === auth()->id() ? '(You)' : '' }}
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 whitespace-nowrap">
                                        Available
                                    </span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="p-4 rounded-xl bg-slate-900/60 border border-slate-800 text-xs text-slate-400">
                        No Twilio numbers loaded yet. Configure Twilio in Settings and click <strong>Sync & Auto-Configure Twilio Numbers</strong>.
                    </div>
                @endif
            </div>

            <!-- Team Table -->
            <div class="bg-[#0F172A]/80 border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
                <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between">
                    <h2 class="text-base font-bold text-white">Team Members ({{ $users->count() }})</h2>
                </div>

                <div class="divide-y divide-slate-800/80">
                    @foreach($users as $member)
                        <div class="p-5 hover:bg-slate-900/40 transition" x-data="{ editing: false }">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex items-start gap-3.5">
                                    <div class="w-10 h-10 rounded-xl flex items-center justify-center font-bold text-sm shrink-0 {{ $member->isAdmin() ? 'bg-indigo-600/25 text-indigo-300 border border-indigo-500/30' : 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' }}">
                                        {{ strtoupper(substr($member->name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-bold text-white text-sm">{{ $member->name }}</span>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider {{ $member->isAdmin() ? 'bg-indigo-500/20 text-indigo-300 border border-indigo-500/30' : 'bg-slate-800 text-slate-300 border border-slate-700' }}">
                                                {{ $member->isAdmin() ? 'Admin' : 'Agent' }}
                                            </span>
                                            @if(!$member->is_active)
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-rose-500/20 text-rose-300 border border-rose-500/30">
                                                    Disabled
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-slate-400 mt-0.5">{{ $member->email }}</div>
                                        <div class="flex flex-wrap items-center gap-3 mt-2 text-[11px] text-slate-400">
                                            <span class="font-mono {{ $member->twilio_phone_number ? 'text-emerald-300' : 'text-amber-300' }}">
                                                📞 {{ $member->twilio_phone_number ?: ($member->isAdmin() ? 'Using Default (' . ($globalCallerId ?: 'Unset') . ')' : 'Not Assigned (Cannot call until assigned)') }}
                                            </span>
                                            <span>•</span>
                                            <span>📋 {{ $member->assigned_contacts_count }} assigned leads</span>
                                            <span>•</span>
                                            <span>📈 {{ $member->calls_today_count }} calls today ({{ $member->total_calls_count }} total)</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 shrink-0">
                                    <button type="button" @click="editing = !editing"
                                        class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 transition cursor-pointer">
                                        Edit / Assign Number
                                    </button>
                                    @if($member->id !== auth()->id())
                                        <form method="POST" action="{{ route('users.toggle-active', $member) }}">
                                            @csrf
                                            <button type="submit"
                                                class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer {{ $member->is_active ? 'bg-rose-500/10 hover:bg-rose-500/20 text-rose-300 border-rose-500/30' : 'bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 border-emerald-500/30' }}">
                                                {{ $member->is_active ? 'Disable' : 'Activate' }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>

                            <!-- Inline Edit Panel -->
                            <form x-show="editing" x-cloak method="POST" action="{{ route('users.update', $member) }}"
                                class="mt-4 pt-4 border-t border-slate-800 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                                @csrf
                                @method('PUT')

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Name</label>
                                    <input type="text" name="name" value="{{ $member->name }}" required
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Email</label>
                                    <input type="email" name="email" value="{{ $member->email }}" required
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">New Password (optional)</label>
                                    <input type="password" name="password" minlength="6" placeholder="Leave blank to keep"
                                        class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Role</label>
                                    <select name="role" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                        <option value="agent" {{ !$member->isAdmin() ? 'selected' : '' }}>Agent</option>
                                        <option value="admin" {{ $member->isAdmin() ? 'selected' : '' }}>Admin</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Timezone</label>
                                    <select name="timezone" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                        @foreach($timezones as $tzKey => $tzLabel)
                                            <option value="{{ $tzKey }}" {{ ($member->timezone ?? 'Asia/Dhaka') === $tzKey ? 'selected' : '' }}>{{ $tzLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400 mb-1">Twilio Number</label>
                                    @if(count($twilioNumbers) > 0)
                                        <select name="twilio_phone_number" class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                            <option value="">-- System Default --</option>
                                            @foreach($twilioNumbers as $pn)
                                                @php
                                                    $digits = preg_replace('/[^\d]/', '', $pn['phone_number']);
                                                    if (strlen($digits) > 10 && str_starts_with($digits, '1')) {
                                                        $digits = substr($digits, -10);
                                                    }
                                                    $owner = $numberAssignments[$digits] ?? null;
                                                    $isMine = $owner && $owner->id === $member->id;
                                                @endphp
                                                <option value="{{ $pn['phone_number'] }}" {{ $isMine ? 'selected' : '' }} {{ ($owner && !$isMine) ? 'disabled' : '' }}>
                                                    {{ $pn['phone_number'] }}
                                                    @if($isMine)
                                                        — Assigned to {{ $member->name }}
                                                    @elseif($owner)
                                                        — Assigned to {{ $owner->name }}
                                                    @else
                                                        — Available
                                                    @endif
                                                </option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input type="text" name="twilio_phone_number" value="{{ $member->twilio_phone_number }}" placeholder="+15551234567"
                                            class="w-full px-3 py-2 rounded-lg bg-slate-900 border border-slate-700 text-xs text-white">
                                    @endif
                                </div>

                                <div class="sm:col-span-2 lg:col-span-3 flex justify-end gap-2 pt-1">
                                    <button type="button" @click="editing = false" class="px-3 py-1.5 rounded-lg text-xs text-slate-400 hover:text-white">Cancel</button>
                                    <button type="submit" class="px-4 py-1.5 rounded-lg text-xs font-semibold bg-indigo-600 hover:bg-indigo-500 text-white cursor-pointer">
                                        Save Changes
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
