<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Unsubscribe</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 flex items-center justify-center min-h-screen px-4 selection:bg-indigo-500 selection:text-white">
    <div class="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-8 text-center shadow-2xl space-y-5">
        <div class="w-14 h-14 rounded-2xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mx-auto border border-indigo-500/20 text-2xl">
            ✉️
        </div>

        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-white tracking-tight">Unsubscribe Confirmation</h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-2 leading-relaxed">
                Please confirm that you would like to stop receiving outreach emails sent to:
            </p>
            <div class="mt-2.5 inline-block px-3 py-1 rounded-lg bg-slate-950 border border-slate-800 text-indigo-300 font-mono text-xs font-semibold">
                {{ $contact->email }}
            </div>
        </div>

        <form action="{{ route('unsubscribe', $token) }}" method="POST" class="pt-2">
            @csrf
            <button type="submit" class="w-full bg-rose-600 hover:bg-rose-500 text-white font-semibold py-3 px-5 rounded-xl text-xs sm:text-sm transition duration-150 shadow-lg shadow-rose-900/40 flex items-center justify-center space-x-2">
                <span>Confirm & Unsubscribe</span>
            </button>
        </form>

        <p class="text-[11px] text-slate-500 leading-normal">
            To prevent automatic security scanners from accidentally removing you, clicking above confirms your request.
        </p>
    </div>
</body>
</html>
