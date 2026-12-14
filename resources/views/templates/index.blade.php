@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="bg-gradient-to-b from-slate-900 to-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">Email Templates Library</h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Save your best cold email scripts and load them into any campaign with 1 click.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Create Template Form -->
        <div class="bg-slate-900/60 p-6 rounded-2xl border border-slate-800/80 space-y-4 h-fit">
            <h2 class="text-sm font-bold text-white border-b border-slate-800 pb-3">Save New Template</h2>
            <form action="{{ route('templates.store') }}" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Template Name</label>
                    <input type="text" name="name" required placeholder="e.g. SaaS Intro Pitch"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Category</label>
                    <input type="text" name="category" value="Cold Outreach" placeholder="Cold Outreach / Follow-up"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Subject Template</label>
                    <input type="text" name="subject" required placeholder="Quick question about @{{ company }}"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono focus:ring-2 focus:ring-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Body Template (Supports Spintax & Variables)</label>
                    <textarea name="body" rows="6" required placeholder="{Hi|Hey} @{{ first_name | there }},&#10;&#10;Noticed @{{ company }}..."
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white font-mono focus:ring-2 focus:ring-indigo-500 focus:outline-none"></textarea>
                </div>
                <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-500 text-white font-semibold py-2.5 rounded-xl text-xs transition shadow-sm">
                    Save Template
                </button>
            </form>
        </div>

        <!-- Saved Templates List -->
        <div class="lg:col-span-2 space-y-4">
            @if($templates->isEmpty())
                <div class="bg-slate-900/60 p-12 rounded-2xl border border-slate-800/80 text-center">
                    <h3 class="text-base font-bold text-white">No Saved Templates Yet</h3>
                    <p class="text-slate-400 text-xs mt-1">Create your first reusable cold email template on the left.</p>
                </div>
            @else
                @foreach($templates as $tpl)
                    <div class="bg-slate-900/60 p-5 rounded-2xl border border-slate-800/80 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex items-center space-x-2">
                                    <h3 class="text-sm font-bold text-white">{{ $tpl->name }}</h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">{{ $tpl->category }}</span>
                                </div>
                                <p class="text-xs text-slate-400 font-mono mt-1">Subject: <span class="text-slate-200">{{ $tpl->subject }}</span></p>
                            </div>
                            <form action="{{ route('templates.destroy', $tpl) }}" method="POST" onsubmit="return confirm('Delete this template?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs text-rose-400 hover:text-rose-300 px-2.5 py-1 rounded-lg bg-rose-500/10 border border-rose-500/20">Delete</button>
                            </form>
                        </div>
                        <pre class="text-xs text-slate-300 font-mono bg-slate-950 p-3.5 rounded-xl border border-slate-850 whitespace-pre-wrap leading-relaxed">{{ $tpl->body }}</pre>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>
@endsection
