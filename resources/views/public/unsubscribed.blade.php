<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unsubscribed Successfully</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 flex items-center justify-center min-h-screen px-4 selection:bg-indigo-500 selection:text-white">
    <div class="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-8 text-center shadow-2xl space-y-4">
        <div class="w-14 h-14 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mx-auto border border-emerald-500/20 text-2xl">
            ✓
        </div>
        <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">
            {{ !empty($already) ? 'Already Unsubscribed' : 'Unsubscribed Successfully' }}
        </h1>
        <p class="text-slate-400 text-xs sm:text-sm leading-relaxed">
            @if(!empty($contact?->email))
                <strong class="text-slate-200 font-mono text-xs">{{ $contact->email }}</strong> has been removed from our outreach list.
            @else
                You have been removed from our outreach list.
            @endif
            You will not receive any further emails from this sender.
        </p>
        <div class="pt-4 border-t border-slate-800 text-[11px] text-slate-500 font-mono">
            Preference Saved &bull; Instant Suppression Active
        </div>
    </div>
</body>
</html>
