<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'InstaReach - Cold Outreach Automation' }}</title>
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Twilio Voice WebRTC SDK (Local + CDN Fallback) -->
    <script src="{{ asset('js/twilio.min.js') }}"></script>
    <script>
        if (typeof Twilio === 'undefined') {
            document.write('<script src="https://cdn.jsdelivr.net/npm/@twilio/voice-sdk/dist/twilio.min.js"><\/script>');
        }
    </script>
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'monospace'],
                    },
                    colors: {
                        brand: {
                            50: '#eef2ff',
                            100: '#e0e7ff',
                            400: '#818cf8',
                            500: '#6366f1',
                            600: '#4f46e5',
                            700: '#4338ca',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        [x-cloak] { display: none !important; }
        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #0f172a; }
        ::-webkit-scrollbar-thumb { background: #334155; border-radius: 9999px; }
        ::-webkit-scrollbar-thumb:hover { background: #475569; }
    </style>
</head>
<body class="min-h-full bg-[#080b11] text-slate-100 font-sans antialiased flex flex-col selection:bg-indigo-500 selection:text-white relative" x-data="{ mobileMenuOpen: false, moreDropdownOpen: false }">
    <!-- Ambient Top Radial Glow (Premium Linear / Vercel Dark Aesthetics) -->
    <div class="fixed inset-0 pointer-events-none z-0 overflow-hidden">
        <div class="absolute -top-36 left-1/2 -translate-x-1/2 w-[1100px] h-[400px] bg-gradient-to-b from-indigo-600/12 via-violet-600/8 to-transparent blur-3xl rounded-full"></div>
        <div class="absolute top-[35%] -left-36 w-[450px] h-[450px] bg-cyan-600/5 blur-3xl rounded-full"></div>
    </div>

    <!-- Modern Sleek Header with Glassmorphism & Segmented Navigation -->
    <header class="sticky top-0 z-50 backdrop-blur-2xl bg-[#080b11]/85 border-b border-white/[0.08] shadow-[0_4px_30px_rgba(0,0,0,0.45)]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 gap-4">
                <!-- Left: Brand Logo -->
                <a href="{{ route('dashboard') }}" class="flex items-center space-x-3 group shrink-0">
                    <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-500 via-indigo-600 to-violet-700 flex items-center justify-center shadow-lg shadow-indigo-500/25 ring-1 ring-white/20 group-hover:scale-105 transition-all duration-200">
                        <svg class="w-5 h-5 text-white drop-shadow" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.59 14.37a6 6 0 01-5.84 7.38v-4.8m5.84-2.58a14.98 14.98 0 006.16-12.12A14.98 14.98 0 009.631 8.41m5.96 5.96a14.926 14.926 0 01-5.841 2.58m-.119-8.54a6 6 0 00-7.381 5.84h4.8m2.58-5.84a14.927 14.927 0 00-2.58 5.84m2.699 2.7c-.103.021-.207.041-.311.06a15.09 15.09 0 01-2.448-2.448 14.9 14.9 0 01.06-.312m-2.24 2.39a4.493 4.493 0 00-1.757 4.306 4.493 4.493 0 004.306-1.758M16.5 9a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z" />
                        </svg>
                    </div>
                    <div class="flex flex-col">
                        <div class="flex items-center space-x-1.5">
                            <span class="text-base font-extrabold tracking-tight text-white leading-none">InstaReach</span>
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-indigo-500/15 text-indigo-300 border border-indigo-500/25 tracking-wider uppercase">Pro</span>
                        </div>
                        <span class="text-[10px] font-medium text-slate-400 tracking-wider uppercase leading-none mt-0.5">Cold Engine</span>
                    </div>
                </a>

                @php
                    $isAdminUser = auth()->user()?->isAdmin() ?? false;
                    $globalUnreadSms = (\Illuminate\Support\Facades\Schema::hasTable('sms_messages') && auth()->check())
                        ? \App\Models\SmsMessage::where('user_id', auth()->id())->where('direction', 'inbound')->where('is_read', false)->count()
                        : 0;
                @endphp

                <!-- Center: Tactile Segmented Dock (Balanced & Uncluttered) -->
                <nav class="hidden lg:flex items-center p-1 rounded-xl bg-white/[0.03] border border-white/[0.06] shadow-[inset_0_1px_1px_rgba(255,255,255,0.05)] space-x-0.5 shrink-0">
                    <a href="{{ route('dashboard') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('dashboard') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Dashboard</a>
                    @if($isAdminUser)
                        <a href="{{ route('campaigns.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('campaigns.*') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Campaigns</a>
                        <a href="{{ route('mailboxes.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('mailboxes.*') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Mailboxes</a>
                        <a href="{{ route('replies.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('replies.*') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Replies</a>
                    @endif
                    <a href="{{ route('contacts.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('contacts.*') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Contacts</a>
                    <a href="{{ route('dialer.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 flex items-center space-x-1.5 {{ request()->routeIs('dialer.index') ? 'bg-gradient-to-b from-emerald-500/25 to-emerald-600/15 text-emerald-300 shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-emerald-500/35' : 'text-slate-400 hover:text-emerald-300 hover:bg-white/[0.04] border border-transparent' }}">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 {{ request()->routeIs('dialer.index') ? 'animate-pulse' : '' }}"></span>
                        <span>Dialer</span>
                    </a>
                    @if(!$isAdminUser)
                        <a href="{{ route('dialer.logs') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 {{ request()->routeIs('dialer.logs') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">Call Logs</a>
                    @endif
                    <a href="{{ route('sms.index') }}" class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 flex items-center space-x-1.5 {{ request()->routeIs('sms.*') ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white shadow-[0_1px_2px_rgba(0,0,0,0.3),inset_0_1px_0_0_rgba(255,255,255,0.12)] border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">
                        <span>SMS Inbox</span>
                        @if($globalUnreadSms > 0)
                            <span class="px-1.5 py-0.2 bg-emerald-500 text-slate-950 font-bold rounded-full text-[10px] leading-tight shadow-[0_0_8px_rgba(16,185,129,0.5)]">{{ $globalUnreadSms }}</span>
                        @endif
                    </a>

                    @if($isAdminUser)
                        <!-- Dropdown for More Tools & Settings (Admin Only) -->
                        <div class="relative" @click.outside="moreDropdownOpen = false" @keydown.escape.window="moreDropdownOpen = false">
                            <button @click="moreDropdownOpen = !moreDropdownOpen" type="button"
                                class="px-2.5 xl:px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-150 flex items-center space-x-1 {{ (request()->routeIs('templates.*') || request()->routeIs('analytics.*') || request()->routeIs('suppressions.*') || request()->routeIs('settings.*') || request()->routeIs('dialer.logs') || request()->routeIs('users.*')) ? 'bg-gradient-to-b from-indigo-500/25 to-indigo-600/15 text-white border border-indigo-500/30' : 'text-slate-400 hover:text-slate-200 hover:bg-white/[0.04] border border-transparent' }}">
                                <span>More</span>
                                <svg class="w-3.5 h-3.5 transition-transform duration-200 text-slate-400" :class="moreDropdownOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div x-show="moreDropdownOpen" x-cloak x-transition:enter="transition ease-out duration-100"
                                x-transition:enter-start="transform opacity-0 scale-95" x-transition:enter-end="transform opacity-100 scale-100"
                                x-transition:leave="transition ease-in duration-75" x-transition:leave-start="transform opacity-100 scale-100"
                                x-transition:leave-end="transform opacity-0 scale-95"
                                class="absolute right-0 mt-2 w-56 rounded-2xl bg-slate-900 border border-slate-700 shadow-2xl shadow-black py-2.5 z-[100] ring-1 ring-slate-700/80">
                                
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">Outreach Tools</div>
                                <a href="{{ route('templates.index') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('templates.*') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <span>Email Templates</span>
                                </a>
                                <a href="{{ route('analytics.index') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('analytics.*') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                    <span>Analytics & Reports</span>
                                </a>
                                <a href="{{ route('dialer.logs') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('dialer.logs') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <span>Call History & Logs</span>
                                </a>

                                <div class="my-1.5 border-t border-slate-800"></div>
                                <div class="px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-slate-500">Team & Governance</div>
                                <a href="{{ route('users.index') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('users.*') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span>Team &amp; Twilio Numbers</span>
                                </a>
                                <a href="{{ route('suppressions.index') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('suppressions.*') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                    </svg>
                                    <span>Suppression List</span>
                                </a>
                                <a href="{{ route('settings.index') }}" @click="moreDropdownOpen = false"
                                    class="flex items-center space-x-2.5 px-3.5 py-2 text-xs font-medium transition {{ request()->routeIs('settings.*') ? 'text-indigo-400 bg-indigo-950/40' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span>System Settings</span>
                                </a>
                            </div>
                        </div>
                    @endif
                </nav>

                <!-- Right: Status & Logout (Generous Spacing & Sleek Border Divider) -->
                <div class="flex items-center space-x-3 shrink-0 pl-2">
                    <div class="hidden sm:flex items-center space-x-2 px-3 py-1.5 rounded-full bg-emerald-950/40 border border-emerald-500/30 text-[11px] text-emerald-300 shadow-[0_0_15px_rgba(16,185,129,0.15)]">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-400"></span>
                        </span>
                        <span class="font-semibold tracking-wide">Engine Live</span>
                    </div>

                    <div class="hidden sm:block h-4 w-px bg-white/10"></div>

                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="text-xs font-semibold text-slate-300 hover:text-white px-3 py-1.5 rounded-xl border border-white/[0.08] hover:border-white/[0.2] bg-white/[0.03] hover:bg-white/[0.07] transition duration-200 flex items-center space-x-1.5 shadow-sm active:scale-95">
                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                            </svg>
                            <span class="whitespace-nowrap">Sign Out</span>
                        </button>
                    </form>

                    <!-- Mobile Toggle -->
                    <button @click="mobileMenuOpen = !mobileMenuOpen" class="lg:hidden p-2 rounded-lg text-slate-400 hover:text-white hover:bg-slate-900 border border-slate-800">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path x-show="!mobileMenuOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7" />
                            <path x-show="mobileMenuOpen" x-cloak stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Mobile & Tablet Nav Menu -->
        <div x-show="mobileMenuOpen" x-cloak x-transition class="lg:hidden border-t border-slate-800 bg-slate-950/95 backdrop-blur-xl px-4 py-4 space-y-3">
            <div class="space-y-1">
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold px-3">Outreach Core</span>
                <a href="{{ route('dashboard') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('dashboard') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>Dashboard</span>
                </a>
                @if($isAdminUser)
                    <a href="{{ route('campaigns.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('campaigns.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Campaigns</span>
                    </a>
                    <a href="{{ route('mailboxes.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('mailboxes.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Mailboxes</span>
                    </a>
                    <a href="{{ route('replies.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('replies.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Replies Feed</span>
                    </a>
                @endif
                <a href="{{ route('contacts.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('contacts.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>Contacts / Leads</span>
                </a>
                <a href="{{ route('dialer.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('dialer.index') ? 'bg-emerald-600/15 text-emerald-400 border border-emerald-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>📞 Cold Calling Dialer</span>
                </a>
                <a href="{{ route('dialer.logs') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('dialer.logs') ? 'bg-emerald-600/15 text-emerald-400 border border-emerald-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span>📋 Call History & Logs</span>
                </a>
                <a href="{{ route('sms.index') }}" class="flex items-center justify-between px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('sms.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                    <span class="flex items-center space-x-2">
                        <span>💬 2-Way SMS Inbox</span>
                    </span>
                    @if(!empty($globalUnreadSms) && $globalUnreadSms > 0)
                        <span class="px-2 py-0.5 bg-emerald-500 text-slate-950 font-bold rounded-full text-[10px]">{{ $globalUnreadSms }} new</span>
                    @endif
                </a>
            </div>

            @if($isAdminUser)
                <div class="pt-2 border-t border-slate-900 space-y-1">
                    <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold px-3">Tools & Analytics</span>
                    <a href="{{ route('templates.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('templates.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Templates</span>
                    </a>
                    <a href="{{ route('analytics.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('analytics.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Analytics</span>
                    </a>
                </div>

                <div class="pt-2 border-t border-slate-900 space-y-1">
                    <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold px-3">Team &amp; System</span>
                    <a href="{{ route('users.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('users.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Team &amp; Twilio Numbers</span>
                    </a>
                    <a href="{{ route('suppressions.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('suppressions.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Suppression List</span>
                    </a>
                    <a href="{{ route('settings.index') }}" class="flex items-center space-x-2.5 px-3 py-2 rounded-lg text-xs font-semibold {{ request()->routeIs('settings.*') ? 'bg-indigo-600/15 text-indigo-400 border border-indigo-500/30' : 'text-slate-300 hover:bg-slate-900' }}">
                        <span>Settings & Alerts</span>
                    </a>
                </div>
            @endif
        </div>
    </header>

    <!-- Global Toast / Notifications -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-5 w-full">
        @if(session('status'))
            <div class="bg-indigo-950/60 border border-indigo-500/30 text-indigo-200 px-4 py-3 rounded-xl flex items-center justify-between shadow-lg shadow-indigo-950/40 text-xs font-medium mb-4 backdrop-blur-md">
                <div class="flex items-center space-x-2.5">
                    <svg class="w-4 h-4 text-indigo-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>{{ session('status') }}</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-indigo-400 hover:text-white transition">&times;</button>
            </div>
        @endif

        @if(session('error'))
            <div class="bg-rose-950/60 border border-rose-500/30 text-rose-200 px-4 py-3 rounded-xl flex items-center justify-between shadow-lg shadow-rose-950/40 text-xs font-medium mb-4 backdrop-blur-md">
                <div class="flex items-center space-x-2.5">
                    <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>{{ session('error') }}</span>
                </div>
                <button onclick="this.parentElement.remove()" class="text-rose-400 hover:text-white transition">&times;</button>
            </div>
        @endif

        @if($errors->any())
            <div class="bg-rose-950/60 border border-rose-500/30 text-rose-200 px-4 py-3 rounded-xl flex items-center justify-between shadow-lg shadow-rose-950/40 text-xs font-medium mb-4 backdrop-blur-md">
                <div class="flex items-center space-x-2.5">
                    <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <div>
                        <span class="font-bold">Validation Error:</span>
                        <ul class="list-disc list-inside mt-1 space-y-0.5">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <button onclick="this.parentElement.remove()" class="text-rose-400 hover:text-white transition">&times;</button>
            </div>
        @endif
    </div>

    <!-- Main Content Area -->
    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 w-full">
        @yield('content')
    </main>

    <!-- Modern Sleek Footer -->
    <footer class="border-t border-white/[0.06] bg-[#070a10]/80 backdrop-blur-md py-6 text-xs text-slate-500 relative z-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="flex items-center space-x-2">
                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                <span class="font-medium text-slate-400">InstaReach Cold Engine</span>
                <span>&bull;</span>
                <span>High-Deliverability Infrastructure</span>
            </div>
            <div class="flex items-center space-x-4 text-[11px] text-slate-500 font-mono">
                <span>Cron-Optimized (Hostinger/VPS)</span>
                <span>&bull;</span>
                <span class="text-emerald-400 font-medium">Dual-Channel Sync Active</span>
            </div>
        </div>
    </footer>
</body>
</html>
