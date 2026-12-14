<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TPS Email and Call &bull; Business Outreach &amp; Communications Platform</title>
    <meta name="description" content="TPS Email and Call is a unified B2B outreach, Gmail mailbox management, and cloud calling platform operated by TechPeaks Solutions.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-full bg-slate-950 text-slate-100 font-sans antialiased flex flex-col selection:bg-indigo-500 selection:text-white">
    <header class="border-b border-slate-800/80 bg-slate-950/90 backdrop-blur-md sticky top-0 z-20">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="{{ url('/') }}" class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-tr from-indigo-600 to-violet-500 flex items-center justify-center shadow-lg shadow-indigo-500/20">
                    <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
                    </svg>
                </div>
                <div>
                    <span class="text-base font-bold tracking-tight text-white block leading-none">TPS Email and Call</span>
                    <span class="text-[11px] text-slate-400">by TechPeaks Solutions</span>
                </div>
            </a>

            <nav class="flex items-center space-x-5 text-xs sm:text-sm">
                <a href="{{ route('privacy') }}" class="text-slate-300 hover:text-white transition">Privacy Policy</a>
                <a href="{{ route('terms') }}" class="text-slate-300 hover:text-white transition">Terms of Service</a>
                <a href="{{ route('login') }}" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-4 py-2 rounded-xl transition shadow-lg shadow-indigo-600/25">
                    Sign In
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1 max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-20 w-full">
        <div class="max-w-3xl">
            <div class="inline-flex items-center space-x-2 px-3 py-1 rounded-full bg-indigo-500/10 border border-indigo-500/30 text-indigo-300 text-xs font-medium mb-6">
                <span>TechPeaks Solutions Outreach Suite</span>
            </div>
            <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight text-white leading-tight mb-5">
                TPS Email and Call
            </h1>
            <p class="text-base sm:text-lg text-slate-300 leading-relaxed mb-8">
                <strong>TPS Email and Call</strong> is a business communications and outreach management platform developed by <strong>TechPeaks Solutions</strong>. It helps authorized team operators manage B2B email outreach campaigns, synchronize replies via connected Gmail accounts, and conduct compliant business phone and SMS follow-ups from one unified workspace.
            </p>

            <div class="flex flex-wrap items-center gap-4 mb-14">
                <a href="{{ route('login') }}" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-6 py-3 rounded-xl transition shadow-lg shadow-indigo-600/30 text-sm">
                    Operator Sign In
                </a>
                <a href="{{ route('privacy') }}" class="bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-200 font-semibold px-6 py-3 rounded-xl transition text-sm">
                    Read Privacy Policy
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-14">
            <div class="bg-slate-900/70 border border-slate-800 rounded-2xl p-6">
                <h2 class="text-base font-bold text-white mb-2">Gmail OAuth Outreach &amp; Reply Sync</h2>
                <p class="text-sm text-slate-400 leading-relaxed">
                    Connect authorized Gmail accounts via Google OAuth 2.0 to dispatch scheduled B2B messages, detect prospect replies automatically, and stop follow-up sequences as soon as a contact responds.
                </p>
            </div>
            <div class="bg-slate-900/70 border border-slate-800 rounded-2xl p-6">
                <h2 class="text-base font-bold text-white mb-2">Timezone-Aware Power Dialer &amp; SMS</h2>
                <p class="text-sm text-slate-400 leading-relaxed">
                    Conduct live browser-based outbound voice calls and two-way SMS conversations with built-in local business hours checks, DNC suppression, and automated opt-out compliance.
                </p>
            </div>
            <div class="bg-slate-900/70 border border-slate-800 rounded-2xl p-6">
                <h2 class="text-base font-bold text-white mb-2">Security &amp; Data Protection</h2>
                <p class="text-sm text-slate-400 leading-relaxed">
                    OAuth access tokens, refresh tokens, and third-party API credentials are encrypted at rest. Users retain full control to disconnect mailboxes or revoke Google permissions at any time.
                </p>
            </div>
        </div>

        <section class="bg-slate-900/50 border border-slate-800 rounded-2xl p-6 sm:p-8">
            <h2 class="text-lg font-bold text-white mb-3">How TPS Email and Call Uses Google User Data</h2>
            <p class="text-sm text-slate-300 leading-relaxed mb-3">
                When an operator chooses to connect a Google account to <strong>TPS Email and Call</strong>, the application requests permission solely to:
            </p>
            <ul class="list-disc list-inside text-sm text-slate-300 space-y-1.5 mb-4">
                <li>Read the connected account's email address to identify the sender mailbox.</li>
                <li>Send scheduled outreach emails initiated directly by the user (`gmail.send`).</li>
                <li>Read inbox thread metadata for active outreach campaigns so human replies automatically halt automated follow-ups (`gmail.modify`).</li>
            </ul>
            <p class="text-xs text-slate-400">
                TPS Email and Call adheres strictly to the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener noreferrer" class="text-indigo-400 underline">Google API Services User Data Policy</a>, including the Limited Use requirements. We do not sell Google user data or use Gmail content to train generalized AI models.
            </p>
        </section>
    </main>

    <footer class="border-t border-slate-800/80 py-6 text-xs text-slate-400">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div>
                &copy; {{ date('Y') }} TechPeaks Solutions &bull; TPS Email and Call &bull; Contact: <a href="mailto:contact@techpeakssolutions.com" class="text-indigo-400 hover:underline">contact@techpeakssolutions.com</a>
            </div>
            <div class="flex items-center space-x-5">
                <a href="{{ route('privacy') }}" class="hover:text-white transition">Privacy Policy</a>
                <a href="{{ route('terms') }}" class="hover:text-white transition">Terms of Service</a>
                <a href="{{ route('login') }}" class="hover:text-white transition">Operator Login</a>
            </div>
        </div>
    </footer>
</body>
</html>
