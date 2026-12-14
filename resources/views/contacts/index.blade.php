@extends('layouts.app')

@section('content')
<div class="space-y-7" x-data="{
    editingListId: null,
    editListName: '',
    editListDesc: '',
    editingContactId: null,
    editContactEmail: '',
    editFirstName: '',
    editLastName: '',
    editCompany: '',
    editWebsite: ''
}">
    <!-- Header -->
    <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-gradient-to-b from-[#111625] to-[#0c101c] p-6 sm:p-7 rounded-2xl border border-white/[0.08] shadow-xl shadow-black/40 overflow-hidden">
        <div class="absolute -top-24 -left-24 w-72 h-72 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10">
            <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white flex items-center space-x-2.5">
                <span>Leads &amp; Audience Database</span>
                <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-indigo-500/15 text-indigo-300 border border-indigo-500/30">{{ $contacts->total() }} Leads</span>
            </h1>
            <p class="text-slate-400 text-xs sm:text-sm mt-1">Upload prospect CSV files, segment batches, check local calling hours, and launch 1-click outreach.</p>
        </div>

        <div class="relative z-10 flex items-center space-x-2.5">
            <a href="{{ route('contacts.export', ['list_id' => request('list_id')]) }}" class="bg-white/[0.04] hover:bg-white/[0.08] text-slate-200 border border-white/[0.08] font-semibold px-4 py-2.5 rounded-xl text-xs transition flex items-center space-x-1.5 shadow-sm">
                <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV {{ isset($activeList) ? "({$activeList->name})" : '(All Leads)' }}</span>
            </a>
        </div>
    </div>

    <!-- Import & Create List Cards -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Lead Import Card with Tabs (CSV vs Paste) -->
        <div class="lg:col-span-2 bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm" x-data="{ tab: 'csv' }">
            <!-- Inline Notifications for Immediate Feedback -->
            @if(session('status'))
                <div class="mb-4 bg-emerald-950/60 border border-emerald-500/30 text-emerald-300 p-3.5 rounded-xl text-xs flex items-center justify-between shadow-lg shadow-emerald-950/40">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                        </svg>
                        <span>{{ session('status') }}</span>
                    </span>
                    <button type="button" onclick="this.parentElement.remove()" class="text-emerald-400 hover:text-white">&times;</button>
                </div>
            @endif
            @if(session('error'))
                <div class="mb-4 bg-rose-950/60 border border-rose-500/30 text-rose-300 p-3.5 rounded-xl text-xs flex items-center justify-between shadow-lg shadow-rose-950/40">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>{{ session('error') }}</span>
                    </span>
                    <button type="button" onclick="this.parentElement.remove()" class="text-rose-400 hover:text-white">&times;</button>
                </div>
            @endif
            @if($errors->any())
                <div class="mb-4 bg-rose-950/60 border border-rose-500/30 text-rose-300 p-3.5 rounded-xl text-xs shadow-lg shadow-rose-950/40">
                    <div class="font-bold mb-1 flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-rose-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        <span>Please fix the following:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 text-[11px] ml-5">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="flex items-center justify-between border-b border-slate-800 pb-3 mb-4">
                <div class="flex items-center space-x-2">
                    <button type="button" @click="tab = 'csv'" :class="tab === 'csv' ? 'bg-indigo-600/10 text-indigo-400 border-indigo-500/30' : 'text-slate-400 border-transparent hover:text-white'"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition flex items-center space-x-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        <span>Upload CSV File</span>
                    </button>
                    <button type="button" @click="tab = 'paste'" :class="tab === 'paste' ? 'bg-indigo-600/10 text-indigo-400 border-indigo-500/30' : 'text-slate-400 border-transparent hover:text-white'"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition flex items-center space-x-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                        <span>Quick Paste Leads</span>
                    </button>
                </div>
                <div class="flex items-center space-x-2">
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        <span>📞 Cold Calling & Email Ready</span>
                    </span>
                    <span class="text-[11px] text-slate-500 font-mono hidden sm:inline">Deduplication Auto-Active</span>
                </div>
            </div>

            <!-- Tab 1: CSV Upload -->
            <div x-show="tab === 'csv'" x-data="{
                csvHeaders: [],
                isUploading: false,
                parseHeaders(e) {
                    const file = e.target.files[0];
                    if (!file) { this.csvHeaders = []; return; }
                    const reader = new FileReader();
                    reader.onload = (ev) => {
                        const firstLine = (ev.target.result || '').split(/\r?\n/)[0] || '';
                        this.csvHeaders = firstLine.split(',').map(h => h.replace(/^\&quot;|\&quot;$/g, '').trim()).filter(Boolean);
                    };
                    reader.readAsText(file.slice(0, 2048));
                }
            }">
                <p class="text-xs text-slate-400 mb-4 flex items-center flex-wrap gap-1.5">
                    <span>Required CSV column:</span>
                    <code class="text-indigo-400 font-mono bg-indigo-500/10 px-1.5 py-0.5 rounded border border-indigo-500/20">email</code>
                    <span>or</span>
                    <code class="text-emerald-400 font-mono bg-emerald-500/10 px-1.5 py-0.5 rounded border border-emerald-500/20">phone</code>
                    <span class="text-slate-400">(Phone-only leads are automatically formatted for the USA Power Dialer!). Unmapped columns are automatically imported as custom variables.</span>
                </p>

                <form action="{{ route('contacts.import') }}" method="POST" enctype="multipart/form-data" @submit="isUploading = true" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">Select CSV File</label>
                            <input type="file" name="csv_file" accept=".csv,.txt" required @change="parseHeaders($event)"
                                class="w-full text-xs text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-600 file:text-white hover:file:bg-indigo-500 cursor-pointer bg-slate-950 rounded-xl border border-slate-800 p-1">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5 flex items-center justify-between">
                                <span>Assign to List / Batch</span>
                                <span class="text-[10px] text-emerald-400 font-normal">Auto-separates batches</span>
                            </label>
                            <select name="contact_list_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                <option value="auto">✨ Auto-create separate list from CSV (Recommended)</option>
                                @foreach($lists as $list)
                                    <option value="{{ $list->id }}" {{ (isset($activeList) && $activeList->id === $list->id) ? 'selected' : '' }}>📁 {{ $list->name }} ({{ $list->contacts_count }} leads)</option>
                                @endforeach
                                <option value="none">-- Don't assign to any list (All Contacts only) --</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1.5">Duplicate Handling</label>
                            <select name="duplicate_mode" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                <option value="skip">Skip Duplicates (Keep existing)</option>
                                <option value="update">Update Existing Lead Info</option>
                            </select>
                        </div>
                    </div>

                    <!-- Smart Column Mapper (auto-shows when CSV selected) -->
                    <div x-show="csvHeaders.length > 0" x-cloak class="bg-slate-950/80 p-4 rounded-xl border border-indigo-500/30 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="text-xs font-bold text-indigo-400">Smart Column Mapper (Detected <span x-text="csvHeaders.length"></span> columns)</div>
                            <span class="text-[11px] text-slate-400">Map <strong class="text-emerald-400">phone</strong> for cold calling, <strong class="text-indigo-400">email</strong> for cold emails</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                            <template x-for="field in ['email', 'phone', 'first_name', 'last_name', 'company', 'website']" :key="field">
                                <div>
                                    <label class="block text-[10px] uppercase font-semibold text-slate-400 mb-1" x-text="field.replace('_', ' ')"></label>
                                    <select :name="'mapping[' + field + ']'" class="w-full bg-slate-900 border border-slate-800 rounded-lg px-2 py-1.5 text-[11px] text-white">
                                        <option value="" x-text="'Auto (' + field + ')'"></option>
                                        <template x-for="h in csvHeaders" :key="h">
                                            <option :value="h" :selected="
                                                h.toLowerCase() === field || 
                                                (field === 'email' && h.toLowerCase().includes('email')) ||
                                                (field === 'phone' && (h.toLowerCase().includes('phone') || h.toLowerCase().includes('mobile') || h.toLowerCase().includes('tel') || h.toLowerCase().includes('cell') || h.toLowerCase().includes('call'))) ||
                                                (field === 'company' && (h.toLowerCase().includes('company') || h.toLowerCase().includes('clinic') || h.toLowerCase().includes('business') || h.toLowerCase().includes('practice'))) ||
                                                (field === 'website' && (h.toLowerCase().includes('website') || h.toLowerCase().includes('site') || h.toLowerCase().includes('url')))
                                            " x-text="h"></option>
                                        </template>
                                    </select>
                                </div>
                            </template>
                        </div>
                    </div>

                    <button type="submit" :disabled="isUploading" class="bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white font-semibold px-4 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center space-x-1.5">
                        <svg x-show="!isUploading" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                        <svg x-show="isUploading" x-cloak class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                        </svg>
                        <span x-text="isUploading ? 'Uploading & Processing CSV...' : 'Upload & Process CSV'"></span>
                    </button>
                </form>
            </div>

            <!-- Tab 2: Quick Paste Leads -->
            <div x-show="tab === 'paste'" x-cloak>
                <div class="flex items-center justify-between mb-1.5">
                    <p class="text-xs text-slate-400">Paste leads. Format per line: <code class="text-indigo-400 font-mono">email, First Name, Company</code> or <code class="text-emerald-400 font-mono">+1-555-123-4567, First Name, Company</code> (or just phone/email).</p>
                </div>

                <form action="{{ route('contacts.paste') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <textarea name="pasted_leads" rows="5" required placeholder="+1-585-446-8606, Dr. Harry, East Avenue Dentistry&#10;john@company.com, John, Acme Corp&#10;+1-585-424-5120, White Spruce Dental&#10;sarah@startup.io, Sarah, Startup IO"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 font-mono leading-relaxed transition"></textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                        <div>
                            <select name="contact_list_id" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                                <option value="">-- Assign to list (Optional) --</option>
                                @foreach($lists as $list)
                                    <option value="{{ $list->id }}" {{ (isset($activeList) && $activeList->id === $list->id) ? 'selected' : '' }}>{{ $list->name }} ({{ $list->contacts_count }} leads)</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-5 py-2 rounded-xl text-xs transition duration-150 shadow-lg shadow-indigo-600/30 flex items-center space-x-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                </svg>
                                <span>Import Pasted Leads</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Segment Lists Card (Create, View, Edit, Clear, Delete) -->
        <div class="bg-slate-900/60 p-6 sm:p-7 rounded-2xl border border-slate-800/80 shadow-sm flex flex-col justify-between">
            <div>
                <h2 class="text-sm font-bold text-white mb-1 flex items-center justify-between">
                    <span class="flex items-center space-x-2">
                        <svg class="w-4 h-4 text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                        <span>Contact Lists</span>
                    </span>
                    <span class="text-xs px-2 py-0.5 rounded-full bg-slate-800 text-indigo-400 font-mono">{{ $lists->count() }}</span>
                </h2>
                <p class="text-xs text-slate-400 mb-3">Segment contacts for targeted outreach.</p>

                <!-- Create Form -->
                <form action="{{ route('contacts.lists.create') }}" method="POST" class="space-y-2 mb-4 pb-4 border-b border-slate-800">
                    @csrf
                    <div>
                        <input type="text" name="name" placeholder="New List Name (e.g. Dental Leads)" required
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    </div>
                    <button type="submit" class="w-full bg-slate-800 hover:bg-slate-750 text-slate-200 font-semibold py-1.5 rounded-xl text-xs transition border border-slate-700">
                        + Add List
                    </button>
                </form>

                <!-- List of Existing Lists with Edit, Clear & Delete -->
                <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                    @forelse($lists as $list)
                        <div class="bg-slate-950/70 p-2.5 rounded-xl border {{ isset($activeList) && $activeList->id === $list->id ? 'border-indigo-500/50 bg-indigo-950/20' : 'border-slate-850' }} flex items-center justify-between text-xs group">
                            <!-- List Name & Lead count -->
                            <a href="{{ route('contacts.index', ['list_id' => $list->id]) }}" class="truncate hover:text-indigo-400 transition flex items-center space-x-2">
                                <span class="font-medium text-slate-200 truncate max-w-[110px]">{{ $list->name }}</span>
                                <span class="text-[10px] px-1.5 py-0.2 rounded bg-slate-800 text-indigo-400 font-mono font-semibold">{{ $list->contacts_count }}</span>
                            </a>

                            <!-- Actions: Assign, Edit, Clear, Delete -->
                            <div class="flex items-center space-x-1 shrink-0">
                                @if(auth()->user()?->isAdmin() && isset($agents) && $agents->isNotEmpty())
                                    @php
                                        $assignState = $list->current_assignee_state ?? 'unassigned';
                                        $currentAssigneeId = $list->current_assignee_id ?? '';
                                        $selectStyle = match ($assignState) {
                                            'single' => 'bg-indigo-950/60 border-indigo-500/50 text-indigo-200',
                                            'mixed' => 'bg-amber-950/40 border-amber-500/40 text-amber-300',
                                            default => 'bg-slate-950 border-slate-800 text-slate-400',
                                        };
                                    @endphp
                                    <form action="{{ route('contacts.assign-list', $list) }}" method="POST" class="inline-flex">
                                        @csrf
                                        <select name="assigned_to" data-current="{{ $currentAssigneeId }}"
                                            onchange="if(confirm(this.value ? 'Assign all leads in \'{{ $list->name }}\' to selected agent?' : 'Unassign all leads in \'{{ $list->name }}\'?')) this.form.submit(); else this.value = this.dataset.current;"
                                            class="{{ $selectStyle }} border rounded-md px-1.5 py-0.5 text-[10px] font-medium focus:outline-none max-w-[105px]" title="Current batch assignee (change to reassign)">
                                            <option value="">
                                                @if($assignState === 'single')
                                                    Unassign
                                                @elseif($assignState === 'mixed')
                                                    Mixed (Assign...)
                                                @else
                                                    Unassigned
                                                @endif
                                            </option>
                                            @foreach($agents as $ag)
                                                <option value="{{ $ag->id }}" {{ (string) $currentAssigneeId === (string) $ag->id ? 'selected' : '' }}>
                                                    👤 {{ $ag->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif
                                @if(auth()->user()?->isAdmin() || (int) $list->user_id === (int) auth()->id())
                                    <button type="button" @click="editingListId = {{ $list->id }}; editListName = @js($list->name); editListDesc = @js($list->description ?? '')"
                                        class="text-slate-400 hover:text-indigo-400 transition p-1" title="Rename List">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>

                                    <form action="{{ route('contacts.lists.clear', $list) }}" method="POST" onsubmit="return confirm('Remove all contacts from list \'{{ $list->name }}\'?')">
                                        @csrf
                                        <button type="submit" class="text-slate-400 hover:text-amber-400 transition p-1" title="Clear/Unlink Leads from List">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6" />
                                            </svg>
                                        </button>
                                    </form>

                                    <form action="{{ route('contacts.lists.delete-contacts', $list) }}" method="POST" onsubmit="return confirm('PERMANENT DELETION: Are you sure you want to permanently delete ALL {{ $list->contacts_count }} contact(s) in batch \'{{ $list->name }}\' from your database?')">
                                        @csrf
                                        <input type="hidden" name="delete_list" value="1">
                                        <button type="submit" class="text-rose-400 hover:text-rose-300 transition p-1 hover:bg-rose-500/20 rounded" title="Permanently Delete Batch & All Contacts">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </form>

                                    <form action="{{ route('contacts.lists.destroy', $list) }}" method="POST" onsubmit="return confirm('Delete list \'{{ $list->name }}\' (keeps contacts in database)?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-slate-400 hover:text-rose-400 transition p-1" title="Delete List Only (Keep Contacts)">
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-4 text-slate-500 text-xs">No lists created yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- Edit List Modal (Alpine.js) -->
    <div x-show="editingListId !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="editingListId = null" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-bold text-white">Edit Contact List</h3>

            <form :action="'{{ url('/contacts/lists') }}/' + editingListId" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">List Name</label>
                    <input type="text" name="name" x-model="editListName" required
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Description (Optional)</label>
                    <input type="text" name="description" x-model="editListDesc"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="editingListId = null" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Contact Modal (Alpine.js) -->
    <div x-show="editingContactId !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-sm">
        <div @click.away="editingContactId = null" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <div>
                <h3 class="text-base font-bold text-white">Edit Contact Details</h3>
                <p class="text-xs text-slate-400 mt-0.5" x-text="editContactEmail"></p>
            </div>

            <form :action="'{{ url('/contacts') }}/' + editingContactId" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">First Name</label>
                        <input type="text" name="first_name" x-model="editFirstName"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1">Last Name</label>
                        <input type="text" name="last_name" x-model="editLastName"
                            class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Company</label>
                    <input type="text" name="company" x-model="editCompany"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-300 mb-1">Website</label>
                    <input type="text" name="website" x-model="editWebsite"
                        class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white">
                </div>

                <div class="flex justify-end space-x-2 pt-2">
                    <button type="button" @click="editingContactId = null" class="px-4 py-2 rounded-xl border border-slate-800 text-xs font-medium text-slate-400 hover:text-white">Cancel</button>
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-white font-semibold px-4 py-2 rounded-xl text-xs transition">Update Contact</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Contacts Table -->
    <div x-data="{ 
        selectedIds: [], 
        selectAllMatching: false, 
        bulkAction: 'move_to_list', 
        toggleAll(checked) { 
            this.selectedIds = checked ? Array.from(document.querySelectorAll('.contact-cb')).map(el => el.value) : []; 
            if (!checked) this.selectAllMatching = false;
        } 
    }" class="bg-slate-900/60 rounded-2xl border border-slate-800/80 overflow-hidden shadow-sm">
        <div class="p-5 sm:p-6 border-b border-slate-800/80 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold text-white text-base tracking-tight">Contacts ({{ $contacts->total() }})</h2>
                    @if(isset($activeList))
                        <div class="inline-flex items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                                <span>Batch List: {{ $activeList->name }}</span>
                                <a href="{{ route('contacts.index') }}" class="text-indigo-300 hover:text-white ml-1 font-bold" title="Clear list filter">&times;</a>
                            </span>

                            <form action="{{ route('contacts.lists.delete-contacts', $activeList) }}" method="POST" onsubmit="return confirm('PERMANENT DELETION WARNING: Are you sure you want to permanently delete ALL {{ $contacts->total() }} contacts in batch \'{{ $activeList->name }}\' from database? This cannot be undone!')">
                                @csrf
                                <button type="submit" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 transition flex items-center space-x-1" title="Permanently delete all contacts in this batch">
                                    <svg class="w-3 h-3 text-rose-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                    <span>Delete Entire Batch (All {{ $contacts->total() }} Leads)</span>
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
                <p class="text-xs text-slate-400 mt-0.5">Deduplicated prospect contacts with tags, lead stages, and bulk actions.</p>
                @if(isset($callingStats))
                    <div class="flex flex-wrap items-center gap-2 mt-2 pt-2 border-t border-slate-800/60 text-xs">
                        <span class="text-slate-500 font-medium">Batch Calling Pulse:</span>
                        <span class="px-2 py-0.5 rounded-md bg-slate-800/80 text-slate-300 font-mono">Total: {{ $callingStats['total'] }}</span>
                        <span class="px-2 py-0.5 rounded-md bg-emerald-500/10 text-emerald-300 border border-emerald-500/20 font-mono">📞 {{ $callingStats['called'] }} Called</span>
                        <span class="px-2 py-0.5 rounded-md bg-amber-500/10 text-amber-300 border border-amber-500/20 font-mono">⏭️ {{ $callingStats['skipped'] }} Skipped (Call Later)</span>
                        <span class="px-2 py-0.5 rounded-md bg-slate-800 text-slate-400 font-mono">⏳ {{ $callingStats['uncalled'] }} Uncalled</span>
                    </div>
                @endif
            </div>

            <form method="GET" action="{{ route('contacts.index') }}" class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
                @if(auth()->user()?->isAdmin() && isset($agents) && $agents->isNotEmpty())
                    <select name="agent_id" onchange="this.form.submit()" class="bg-slate-950 border border-indigo-500/40 rounded-xl px-2.5 py-2 text-xs text-indigo-200 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                        <option value="">All Team Leads</option>
                        @foreach($agents as $ag)
                            <option value="{{ $ag->id }}" {{ (string) ($selectedAgentId ?? '') === (string) $ag->id ? 'selected' : '' }}>
                                👤 {{ $ag->name }} {{ $ag->isAdmin() ? '(Admin)' : '(Agent)' }}
                            </option>
                        @endforeach
                    </select>
                @endif
                <select name="list_id" onchange="this.form.submit()" class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Batches / Lists</option>
                    @foreach($lists as $l)
                        <option value="{{ $l->id }}" {{ (string) request('list_id') === (string) $l->id ? 'selected' : '' }}>
                            📁 {{ $l->name }} ({{ $l->contacts_count }})
                        </option>
                    @endforeach
                </select>
                <select name="call_status" onchange="this.form.submit()" class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Call Statuses</option>
                    <option value="uncalled" {{ request('call_status') === 'uncalled' ? 'selected' : '' }}>⏳ Uncalled Only</option>
                    <option value="called" {{ request('call_status') === 'called' ? 'selected' : '' }}>📞 Called Only</option>
                    <option value="skipped" {{ request('call_status') === 'skipped' ? 'selected' : '' }}>⏭️ Skipped (Call Later)</option>
                    <option value="interested" {{ request('call_status') === 'interested' ? 'selected' : '' }}>⭐ Interested</option>
                    <option value="callback" {{ request('call_status') === 'callback' ? 'selected' : '' }}>📅 Callback</option>
                    <option value="no_answer" {{ request('call_status') === 'no_answer' ? 'selected' : '' }}>📵 No Answer</option>
                    <option value="gatekeeper" {{ request('call_status') === 'gatekeeper' ? 'selected' : '' }}>🛡️ Gatekeeper</option>
                    <option value="not_interested" {{ request('call_status') === 'not_interested' ? 'selected' : '' }}>❌ Not Interested</option>
                </select>
                <select name="lead_status" onchange="this.form.submit()" class="bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-slate-200 focus:outline-none focus:ring-1 focus:ring-indigo-500">
                    <option value="">All Stages</option>
                    @foreach(['new' => 'New', 'in_progress' => 'In Progress', 'replied' => 'Replied', 'interested' => 'Interested', 'converted' => 'Converted', 'not_interested' => 'Not Interested', 'bounced' => 'Bounced', 'unsubscribed' => 'Unsubscribed'] as $stKey => $stLabel)
                        <option value="{{ $stKey }}" {{ request('lead_status') === $stKey ? 'selected' : '' }}>{{ $stLabel }}</option>
                    @endforeach
                </select>
                <input type="text" name="tag" value="{{ request('tag') }}" placeholder="Filter tag..."
                    class="w-28 bg-slate-950 border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search email or name..."
                    class="w-44 bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-1 focus:ring-indigo-500">
                <button type="submit" class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-white">Filter</button>
                @if(request()->hasAny(['list_id', 'call_status', 'lead_status', 'tag', 'search']) && (request('list_id') || request('call_status') || request('lead_status') || request('tag') || request('search')))
                    <a href="{{ route('contacts.index') }}" class="px-2.5 py-2 text-xs text-slate-400 hover:text-white transition">Reset</a>
                @endif
            </form>
        </div>

        <!-- Bulk Action Bar -->
        <div x-show="selectedIds.length > 0" x-cloak class="px-6 py-3 bg-indigo-950/40 border-b border-indigo-500/30 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center space-x-3 text-xs">
                <span class="font-bold text-indigo-300">
                    <span x-text="selectAllMatching ? 'All {{ $contacts->total() }}' : selectedIds.length"></span> contact(s) selected
                </span>
                @if($contacts->total() > $contacts->count())
                    <button type="button" @click="selectAllMatching = !selectAllMatching" class="underline text-indigo-300 hover:text-white font-medium cursor-pointer" 
                        x-text="selectAllMatching ? 'Select only current page ({{ $contacts->count() }})' : '⚡ Select ALL {{ $contacts->total() }} contacts in this batch/filter'">
                    </button>
                @endif
            </div>

            <form action="{{ route('contacts.bulk') }}" method="POST" class="flex flex-wrap items-center gap-2"
                onsubmit="if (this.querySelector('[name=action]').value === 'delete') { return confirm('PERMANENT DELETION: Are you sure you want to permanently delete ' + (document.querySelector('[name=select_all_matching]') ? 'ALL {{ $contacts->total() }}' : 'the selected') + ' contact(s)?'); }">
                @csrf
                <input type="hidden" name="list_id" value="{{ request('list_id') }}">
                <input type="hidden" name="call_status" value="{{ request('call_status') }}">
                <input type="hidden" name="lead_status_filter" value="{{ request('lead_status') }}">
                <input type="hidden" name="search" value="{{ request('search') }}">
                
                <template x-if="selectAllMatching">
                    <input type="hidden" name="select_all_matching" value="1">
                </template>
                <template x-if="!selectAllMatching">
                    <div>
                        <template x-for="id in selectedIds" :key="id">
                            <input type="hidden" name="contact_ids[]" :value="id">
                        </template>
                    </div>
                </template>

                <select name="action" x-model="bulkAction" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white">
                    <option value="move_to_list">Add to List</option>
                    @if(auth()->user()?->isAdmin())
                        <option value="assign_to_user">👤 Assign to Agent</option>
                    @endif
                    <option value="add_tag">Add Tag</option>
                    <option value="update_status">Change Lead Stage</option>
                    <option value="suppress">Suppress (Blocklist)</option>
                    <option value="delete" class="text-rose-400 font-bold">🗑️ Delete Selected Contacts</option>
                </select>
                @if(auth()->user()?->isAdmin())
                    <select x-show="bulkAction === 'assign_to_user'" name="assigned_to" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white">
                        <option value="">-- Unassign --</option>
                        @foreach(($agents ?? collect()) as $ag)
                            <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->isAdmin() ? 'Admin' : 'Agent' }})</option>
                        @endforeach
                    </select>
                @endif
                <select x-show="bulkAction === 'move_to_list'" name="target_list_id" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white">
                    <option value="">-- Select List --</option>
                    @foreach($lists as $list)
                        <option value="{{ $list->id }}">{{ $list->name }}</option>
                    @endforeach
                </select>
                <input x-show="bulkAction === 'add_tag'" type="text" name="tag" placeholder="Tag name (e.g. vip)" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white w-36">
                <select x-show="bulkAction === 'update_status'" name="lead_status" class="bg-slate-950 border border-slate-800 rounded-lg px-2.5 py-1.5 text-xs text-white">
                    <option value="new">New</option>
                    <option value="interested">Interested</option>
                    <option value="converted">Converted</option>
                    <option value="not_interested">Not Interested</option>
                </select>
                <button type="submit" class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition"
                    :class="bulkAction === 'delete' ? 'bg-rose-600 hover:bg-rose-500 text-white' : 'bg-indigo-600 hover:bg-indigo-500 text-white'">
                    <span x-text="bulkAction === 'delete' ? 'Delete Contacts' : 'Apply'"></span>
                </button>
            </form>
        </div>

        @if($contacts->isEmpty())
            <div class="p-10 text-center text-slate-400 text-xs">
                No contacts found matching criteria.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-black/30 text-[11px] uppercase tracking-wider font-semibold text-slate-400 border-b border-white/[0.06]">
                        <tr>
                            <th class="pl-6 pr-2 py-3.5 w-8">
                                <input type="checkbox" @change="toggleAll($event.target.checked)" class="rounded bg-slate-900 border-slate-700 text-indigo-600">
                            </th>
                            <th class="px-2 py-3.5 w-10 text-center">#</th>
                            <th class="px-4 py-3.5">Lead / Business</th>
                            <th class="px-4 py-3.5">Batch / List</th>
                            <th class="px-4 py-3.5">Phone &amp; Calling Window</th>
                            <th class="px-4 py-3.5">Stage &amp; Latest Note</th>
                            <th class="px-6 py-3.5 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05] text-xs">
                        @foreach($contacts as $contact)
                            @php
                                $displayTitle = $contact->company ?: ($contact->full_name ?: $contact->email);
                                $initials = collect(preg_split('/\s+/', trim($displayTitle)))->filter()->take(2)->map(fn($w) => strtoupper(mb_substr($w, 0, 1)))->implode('');
                                $initials = $initials ?: 'LD';
                                $rawWeb = trim((string) ($contact->website ?? ''));
                                $hasRealWeb = $rawWeb !== '' && !str_contains(strtolower($rawWeb), 'google.com/maps');
                                $isPlaceholderEmail = str_ends_with(strtolower((string) $contact->email), '@coldlead.local');
                            @endphp
                            <tr class="hover:bg-white/[0.03] transition-colors duration-150 group">
                                <td class="pl-6 pr-2 py-4 align-middle">
                                    <input type="checkbox" value="{{ $contact->id }}" x-model="selectedIds" class="contact-cb rounded bg-slate-900 border-slate-700 text-indigo-600">
                                </td>
                                <td class="px-2 py-4 align-middle text-center font-mono text-[11px] text-slate-500">
                                    {{ ($contacts->firstItem() ?? 1) + $loop->index }}
                                </td>
                                <td class="px-4 py-4 align-middle font-medium text-white">
                                    <div class="flex items-center space-x-3">
                                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-500/20 to-violet-500/20 border border-indigo-500/30 flex items-center justify-center text-xs font-bold text-indigo-300 shrink-0 shadow-sm">
                                            {{ $initials }}
                                        </div>
                                        <div class="min-w-0">
                                            <a href="{{ route('contacts.show', $contact) }}" class="text-xs sm:text-sm font-bold text-white hover:text-indigo-400 transition block truncate max-w-[260px]" title="{{ $displayTitle }}">
                                                {{ $displayTitle }}
                                            </a>
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 mt-0.5 text-[11px]">
                                                @if($contact->company && $contact->full_name)
                                                    <span class="text-slate-300 font-medium">👤 {{ $contact->full_name }}</span>
                                                    <span class="text-slate-600">&bull;</span>
                                                @endif
                                                @if(!$isPlaceholderEmail)
                                                    <span class="text-slate-400 font-mono truncate max-w-[180px]" title="{{ $contact->email }}">{{ $contact->email }}</span>
                                                    <span class="text-slate-600">&bull;</span>
                                                @else
                                                    <span class="text-slate-400">📞 Phone Lead</span>
                                                    <span class="text-slate-600">&bull;</span>
                                                @endif
                                                @if($hasRealWeb)
                                                    <span class="text-[10px] text-emerald-400/90 font-semibold">🌐 Website</span>
                                                @else
                                                    <span class="text-[10px] text-rose-400/90 font-semibold">🔥 No Website</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 align-middle whitespace-nowrap">
                                    @forelse($contact->lists as $list)
                                        <a href="{{ route('contacts.index', ['list_id' => $list->id]) }}" class="inline-flex items-center bg-indigo-500/10 hover:bg-indigo-500/20 border border-indigo-500/25 px-2.5 py-1 rounded-lg text-[11px] font-medium text-indigo-300 mr-1 transition">{{ $list->name }}</a>
                                    @empty
                                        <span class="text-slate-600">-</span>
                                    @endforelse
                                </td>
                                <td class="px-4 py-4 align-middle whitespace-nowrap">
                                    <div class="flex flex-col gap-1.5">
                                        @if($contact->display_phone)
                                            @php
                                                $contactTz = $contact->resolveTimezone();
                                                $contactLocal = $contactTz ? now()->setTimezone($contactTz) : null;
                                                $isDncContact = $contact->call_disposition === 'dnc' || $contact->lead_status === 'unsubscribed';
                                                $isSafeToCall = !$isDncContact && $contactTz && $contact->isWithinLocalBusinessHours(8, 17);
                                            @endphp
                                            <div class="font-mono text-emerald-400 font-semibold text-xs flex items-center gap-2">
                                                <span>📞 {{ $contact->display_phone }}</span>
                                            </div>
                                        @endif
                                        <div class="flex items-center gap-1.5">
                                            @if($contact->display_phone)
                                                @if($isDncContact)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-red-500/20 border border-red-500/40 text-red-300 text-[10px] font-semibold" title="Do Not Call">🚫 DNC</span>
                                                @elseif($isSafeToCall)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-500/15 border border-emerald-500/30 text-emerald-300 text-[10px] font-semibold" title="Local time: {{ $contactLocal->format('g:i A') }} ({{ $contactTz }}) — Safe to Call (8 AM - 5 PM)">🟢 Safe ({{ $contactLocal->format('g:i A') }})</span>
                                                @elseif($contactLocal)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-500/15 border border-amber-500/30 text-amber-300 text-[10px] font-semibold" title="Local time: {{ $contactLocal->format('g:i A') }} ({{ $contactTz }}) — Outside 8 AM - 5 PM">🌙 {{ $contactLocal->format('g:i A') }}</span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-800 border border-slate-700 text-slate-400 text-[10px] font-semibold" title="Timezone unknown">⚠️ TZ?</span>
                                                @endif
                                            @endif

                                            @if($contact->call_disposition === 'skipped')
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                                    <span>⏭️ Skipped</span>
                                                </span>
                                            @elseif($contact->last_called_at)
                                                @php
                                                    $disp = $contact->call_disposition;
                                                    $badgeBg = match($disp) {
                                                        'interested' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
                                                        'callback' => 'bg-sky-500/15 text-sky-300 border-sky-500/30',
                                                        'not_interested' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
                                                        'dnc' => 'bg-red-500/20 text-red-300 border-red-500/40',
                                                        default => 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
                                                    };
                                                @endphp
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $badgeBg }}">
                                                    <span>✓ {{ ucfirst(str_replace('_', ' ', $disp ?: 'Called')) }}</span>
                                                    <span class="text-[9px] opacity-75">({{ $contact->last_called_at->format('M d') }})</span>
                                                </span>
                                            @elseif($contact->display_phone)
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] bg-slate-800/80 text-slate-400 border border-slate-700">
                                                    ⏳ Uncalled
                                                </span>
                                            @else
                                                <span class="text-[10px] text-slate-600">No phone</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4 align-middle">
                                    @php
                                        $rawCallNote = trim((string) ($contact->latestCallLog?->notes ?? ''));
                                        $isAutoSyncNote = str_starts_with($rawCallNote, '📞 Outbound Call:') || str_starts_with($rawCallNote, '📞 Inbound Call:');
                                        $displayNote = (!$isAutoSyncNote && $rawCallNote !== '') ? $rawCallNote : trim((string) ($contact->notes ?? ''));
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/25 whitespace-nowrap">
                                            {{ ucfirst(str_replace('_', ' ', $contact->lead_status ?? 'new')) }}
                                        </span>
                                        @if(auth()->user()?->isAdmin())
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium {{ $contact->assignedUser ? 'bg-indigo-500/15 text-indigo-300 border border-indigo-500/30' : 'bg-slate-800 text-slate-400 border border-slate-700' }}">
                                                👤 {{ $contact->assignedUser ? $contact->assignedUser->name : 'Unassigned' }}
                                            </span>
                                        @endif
                                        @if($emailBadge = $contact->email_outreach_badge)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $emailBadge['class'] }} whitespace-nowrap" title="{{ $emailBadge['title'] }}">
                                                {{ $emailBadge['label'] }}
                                            </span>
                                        @endif
                                        @if(!empty($contact->tags))
                                            @foreach($contact->tags as $t)
                                                <a href="{{ route('contacts.index', ['tag' => $t]) }}" class="px-1.5 py-0.5 rounded text-[10px] bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 whitespace-nowrap">#{{ $t }}</a>
                                            @endforeach
                                        @endif
                                    </div>
                                    @if($displayNote !== '')
                                        <p class="text-[11px] text-slate-300 mt-1.5 max-w-[220px] truncate" title="{{ $displayNote }}">
                                            📝 {{ $displayNote }}
                                        </p>
                                    @elseif($contact->call_disposition)
                                        <p class="text-[10px] text-slate-500 mt-1 italic">
                                            {{ ucfirst(str_replace('_', ' ', $contact->call_disposition)) }} (no custom note)
                                        </p>
                                    @endif
                                </td>
                                <td class="px-6 py-4 align-middle text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-2">
                                        @if($contact->display_phone)
                                            <a href="{{ route('dialer.index', ['contact_id' => $contact->id, 'list_id' => request('list_id')]) }}"
                                                class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-300 border border-emerald-500/30 transition text-[11px] font-semibold shadow-sm"
                                                title="Open lead in Power Dialer">
                                                <span>📞 Dial</span>
                                            </a>
                                        @endif
                                        <button type="button" @click="editingContactId = {{ $contact->id }}; editContactEmail = @js($contact->email); editFirstName = @js($contact->first_name ?? ''); editLastName = @js($contact->last_name ?? ''); editCompany = @js($contact->company ?? ''); editWebsite = @js($contact->website ?? '')"
                                            class="text-slate-400 hover:text-indigo-400 transition p-1.5 rounded-lg hover:bg-white/[0.05]" title="Edit Contact">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                            </svg>
                                        </button>

                                        <form action="{{ route('contacts.destroy', $contact) }}" method="POST" class="inline-flex" onsubmit="return confirm('Delete this contact?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-slate-500 hover:text-rose-400 transition p-1.5 rounded-lg hover:bg-white/[0.05]" title="Delete Contact">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-800/80">
                {{ $contacts->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
