<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-950">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Policy &bull; TPS Email and Call</title>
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
                <a href="{{ route('terms') }}" class="text-slate-300 hover:text-white">Terms of Service</a>
                <a href="{{ route('login') }}" class="text-indigo-400 hover:text-indigo-300 font-semibold">Sign In</a>
            </div>
        </div>
    </header>

    <main class="flex-1 max-w-4xl mx-auto px-4 sm:px-6 py-12 w-full space-y-8">
        <div>
            <h1 class="text-3xl font-extrabold text-white mb-2">Privacy Policy for TPS Email and Call</h1>
            <p class="text-xs text-slate-400">Effective Date: {{ date('F j, Y') }} &bull; Operated by TechPeaks Solutions</p>
        </div>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">1. Introduction</h2>
            <p>
                This Privacy Policy explains how <strong>TechPeaks Solutions</strong> ("we", "our", or "us") collects, uses, stores, and protects information when authorized users access and operate <strong>TPS Email and Call</strong> at <code>{{ url('/') }}</code>.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">2. Information We Collect</h2>
            <ul class="list-disc list-inside space-y-1.5">
                <li><strong>Account Information:</strong> Operator name, login email address, and encrypted password required for workspace authentication.</li>
                <li><strong>Connected Google / Gmail Account Data:</strong> When you connect a Gmail account via Google OAuth 2.0, we collect your email address and OAuth access/refresh tokens.</li>
                <li><strong>Email Campaign &amp; Reply Metadata:</strong> Campaign templates, recipient contact details uploaded by the operator, outgoing message IDs, and incoming reply metadata associated with active outreach threads so the platform can stop automated follow-ups when a recipient replies.</li>
                <li><strong>Voice &amp; SMS Logs:</strong> Call disposition notes, call durations, and SMS conversation logs handled through Twilio when operators use the built-in dialer or SMS inbox.</li>
            </ul>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">3. How We Use Collected Information</h2>
            <ul class="list-disc list-inside space-y-1.5">
                <li>To send scheduled outreach emails on behalf of the connected mailbox owner.</li>
                <li>To check for replies and bounce notifications on active outreach threads and halt follow-up sequences upon response or opt-out.</li>
                <li>To honor unsubscribe links, Do-Not-Call (DNC) requests, and SMS <code>STOP</code> opt-outs.</li>
                <li>To display campaign performance metrics and notify operators of important replies or account issues.</li>
            </ul>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300 bg-slate-900/60 border border-slate-800 rounded-2xl p-6">
            <h2 class="text-lg font-bold text-white">4. Google API Services User Data Policy &amp; Limited Use Disclosure</h2>
            <p>
                <strong>TPS Email and Call</strong>'s use and transfer to any other app of information received from Google APIs will adhere strictly to the <a href="https://developers.google.com/terms/api-services-user-data-policy" target="_blank" rel="noopener noreferrer" class="text-indigo-400 underline">Google API Services User Data Policy</a>, including the Limited Use requirements.
            </p>
            <ul class="list-disc list-inside space-y-1.5">
                <li>We only request the minimum Gmail permissions necessary (`userinfo.email`, `gmail.send`, and `gmail.modify`) to send user-initiated outreach and sync replies/bounces.</li>
                <li>We do <strong>not</strong> sell, rent, or transfer Google user data to third-party data brokers or advertisers.</li>
                <li>We do <strong>not</strong> use data obtained from Google Workspace or Gmail APIs to develop, improve, or train generalized artificial intelligence (AI) or machine learning models.</li>
                <li>Human access to Gmail content is prohibited unless explicitly authorized by the user for support/debugging or required by law.</li>
            </ul>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">5. Data Security &amp; Encryption</h2>
            <p>
                All OAuth access tokens, refresh tokens, SMTP/IMAP passwords, and third-party API keys stored by <strong>TPS Email and Call</strong> are encrypted at rest using AES-256-CBC authenticated encryption (`Crypt`). All communication with Google APIs, Twilio, and the web dashboard occurs over HTTPS/TLS.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">6. Data Retention &amp; Revocation</h2>
            <p>
                Operators may remove a connected mailbox or delete contact batches directly inside the application at any time. You can also revoke <strong>TPS Email and Call</strong>'s access to your Google account at any time from your <a href="https://myaccount.google.com/permissions" target="_blank" rel="noopener noreferrer" class="text-indigo-400 underline">Google Account Permissions</a> page, after which stored tokens immediately cease to function and can be purged upon request.
            </p>
        </section>

        <section class="space-y-3 text-sm leading-relaxed text-slate-300">
            <h2 class="text-lg font-bold text-white">7. Contact Information</h2>
            <p>
                If you have any questions about this Privacy Policy or wish to request data deletion, please contact:<br>
                <strong>TechPeaks Solutions</strong><br>
                1209 Mountain Road PL NE, Ste R, Albuquerque, NM 87110<br>
                Email: <a href="mailto:contact@techpeakssolutions.com" class="text-indigo-400 underline">contact@techpeakssolutions.com</a>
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
