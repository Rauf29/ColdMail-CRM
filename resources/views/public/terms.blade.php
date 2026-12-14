<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms of Service &bull; TPS Email and Call</title>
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
<body class="min-h-full bg-slate-950 text-slate-200 font-sans antialiased flex flex-col">
    <header class="border-b border-slate-800/80 bg-slate-950/90 backdrop-blur-md">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
            <a href="{{ route('home') }}" class="text-base font-bold text-white">TPS Email and Call</a>
            <div class="flex items-center space-x-4 text-xs sm:text-sm">
                <a href="{{ route('home') }}" class="text-slate-300 hover:text-white">Home</a>
                <a href="{{ route('privacy') }}" class="text-slate-300 hover:text-white">Privacy Policy</a>
                <a href="{{ route('login') }}" class="text-indigo-400 hover:text-indigo-300 font-semibold">Sign In</a>
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-4xl mx-auto px-4 sm:px-6 py-12 w-full space-y-8">
        <div>
            <h1 class="text-3xl font-extrabold text-white mb-2">Terms of Service for TPS Email and Call</h1>
            <p class="text-xs text-slate-400">Effective Date: {{ date('F j, Y') }} &bull; TechPeaks Solutions</p>
        </div>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">1. Acceptance of Terms</h2>
            <p>
                By accessing or using <strong>TPS Email and Call</strong>, operated by <strong>TechPeaks Solutions</strong>, you agree to comply with these Terms of Service and all applicable laws and regulations governing electronic communications.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">2. Lawful Outreach &amp; Compliance</h2>
            <p>
                Operators using TPS Email and Call are strictly required to comply with the CAN-SPAM Act, TCPA regulations, and relevant anti-spam and telemarketing rules, including honoring unsubscribe requests, physical address disclosures, quiet hours, and SMS <code>STOP</code> opt-outs.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">3. Google Account Integration</h2>
            <p>
                Connecting a Gmail mailbox is optional and controlled solely by the account owner via Google OAuth 2.0. You represent that you are authorized to connect any mailbox added to the workspace and may revoke access at any time.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">4. Contact</h2>
            <p>
                Questions regarding these Terms may be sent to <a href="mailto:contact@techpeakssolutions.com" class="text-indigo-400 underline">contact@techpeakssolutions.com</a>.
            </p>
        </section>
    </main>

    <footer class="border-t border-slate-800/80 py-6 text-xs text-slate-400">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 flex justify-between">
            <span>&copy; {{ date('Y') }} TechPeaks Solutions &bull; TPS Email and Call</span>
            <a href="{{ route('home') }}" class="hover:text-white">Back to Home</a>
        </div>
    </footer>
</body>
</html>
