<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Services\Contacts\ContactImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ContactController extends Controller
{
    public function __construct(
        protected ContactImportService $importService
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $userId = $user->id;
        $agentFilter = ($user->isAdmin() && $request->filled('agent_id')) ? (int) $request->input('agent_id') : null;
        $query = Contact::visibleTo($user, $agentFilter)
            ->with(['lists', 'latestCallLog.performedBy', 'assignedUser', 'user', 'campaignRecipients.campaign'])
            ->latest();

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('email', 'like', "%{$search}%")
                  ->orWhere('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('company', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($listId = $request->get('list_id')) {
            $query->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $listId));
        }

        if ($leadStatus = $request->get('lead_status')) {
            $query->where('lead_status', $leadStatus);
        }

        $callStatus = $request->get('call_status');
        if ($callStatus) {
            if ($callStatus === 'uncalled') {
                $query->whereNull('last_called_at')
                      ->where(function ($q) {
                          $q->whereNull('call_disposition')->orWhere('call_disposition', '!=', 'skipped');
                      });
            } elseif ($callStatus === 'called') {
                $query->whereNotNull('last_called_at')->where('call_disposition', '!=', 'skipped');
            } elseif ($callStatus === 'skipped') {
                $query->where('call_disposition', 'skipped');
            } else {
                $query->where('call_disposition', $callStatus);
            }
        }

        if ($tag = $request->get('tag')) {
            $query->whereJsonContains('tags', trim($tag));
        }

        $contacts = $query->paginate(25)->withQueryString();
        $lists = ContactList::when(!$user->isAdmin(), function ($q) use ($user, $userId) {
            $q->whereHas('contacts', fn ($cq) => $cq->visibleTo($user))
                ->orWhere(function ($sub) use ($userId) {
                    $sub->where('user_id', $userId)->doesntHave('contacts');
                });
        })
            ->with('user')
            ->withCount(['contacts' => function ($cq) use ($user) {
                if (!$user->isAdmin()) {
                    $cq->visibleTo($user);
                }
            }])
            ->latest()
            ->get();

        if ($user->isAdmin() && $lists->isNotEmpty()) {
            $listAssigneeMap = \DB::table('contact_list_members')
                ->join('contacts', 'contacts.id', '=', 'contact_list_members.contact_id')
                ->whereIn('contact_list_members.contact_list_id', $lists->pluck('id'))
                ->select('contact_list_members.contact_list_id', 'contacts.assigned_to')
                ->distinct()
                ->get()
                ->groupBy('contact_list_id');

            foreach ($lists as $l) {
                $rows = $listAssigneeMap->get($l->id) ?? collect();
                $assignees = $rows->pluck('assigned_to')->filter()->unique()->values();
                $hasUnassigned = $rows->contains(fn ($r) => $r->assigned_to === null);

                if ($assignees->count() === 1 && !$hasUnassigned) {
                    $l->current_assignee_id = (int) $assignees->first();
                    $l->current_assignee_state = 'single';
                } elseif ($assignees->isNotEmpty()) {
                    $l->current_assignee_id = null;
                    $l->current_assignee_state = 'mixed';
                } else {
                    $l->current_assignee_id = null;
                    $l->current_assignee_state = 'unassigned';
                }
            }
        }

        $activeList = $listId ? $lists->firstWhere('id', (int) $listId) : null;

        // Calling stats for this view/list
        $statsBase = Contact::visibleTo($user, $agentFilter);
        if ($listId) {
            $statsBase->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $listId));
        }
        $callingStats = [
            'total' => (clone $statsBase)->count(),
            'callable' => (clone $statsBase)->where(function ($q) {
                $q->whereNotNull('phone')
                    ->orWhereNotNull('custom_variables->phone')
                    ->orWhereNotNull('custom_variables->phone_number')
                    ->orWhereNotNull('custom_variables->Phone');
            })->count(),
            'called' => (clone $statsBase)->whereNotNull('last_called_at')->where('call_disposition', '!=', 'skipped')->count(),
            'skipped' => (clone $statsBase)->where('call_disposition', 'skipped')->count(),
            'uncalled' => (clone $statsBase)->whereNull('last_called_at')->where(function ($q) {
                $q->whereNull('call_disposition')->orWhere('call_disposition', '!=', 'skipped');
            })->count(),
        ];

        $agents = $user->isAdmin()
            ? \App\Models\User::where('is_active', true)->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")->orderBy('name')->get()
            : collect();

        return view('contacts.index', [
            'contacts' => $contacts,
            'lists' => $lists,
            'activeList' => $activeList,
            'callingStats' => $callingStats,
            'callStatus' => $callStatus,
            'agents' => $agents,
            'selectedAgentId' => $agentFilter,
        ]);
    }

    public function import(Request $request)
    {
        $rawFile = $request->file('csv_file');
        \Log::info("CSV Upload Debug: ", [
            'has_file' => $request->hasFile('csv_file'),
            'is_valid' => $rawFile ? $rawFile->isValid() : null,
            'error_code' => $rawFile ? $rawFile->getError() : null,
            'error_message' => $rawFile ? $rawFile->getErrorMessage() : null,
            'client_name' => $rawFile ? $rawFile->getClientOriginalName() : null,
            'client_size' => $rawFile ? $rawFile->getSize() : null,
            'pathname' => $rawFile ? $rawFile->getPathname() : null,
            'files_global' => $_FILES,
        ]);

        if (!$rawFile) {
            return back()->with('error', 'No file was received. Please ensure your file is within the 2MB limit or select a valid CSV file.');
        }

        if (!$rawFile->isValid()) {
            $errCode = $rawFile->getError();
            $errMsg = match ($errCode) {
                \UPLOAD_ERR_INI_SIZE => 'File is too large (exceeds server upload limit of 2MB).',
                \UPLOAD_ERR_FORM_SIZE => 'File exceeds form size limit.',
                \UPLOAD_ERR_PARTIAL => 'File was only partially uploaded. Please try again.',
                \UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
                \UPLOAD_ERR_NO_TMP_DIR => 'Server temporary directory missing.',
                \UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                default => $rawFile->getErrorMessage(),
            };
            return back()->with('error', 'CSV Upload Error: ' . $errMsg);
        }

        $ext = strtolower($rawFile->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt'], true)) {
            return back()->with('error', 'Uploaded file must be a .csv or .txt file.');
        }

        $request->validate([
            'contact_list_id' => ['nullable'],
            'duplicate_mode' => ['nullable', 'in:skip,update'],
            'mapping' => ['nullable', 'array'],
        ]);

        $file = $request->file('csv_file');
        $mappingInput = $request->input('mapping', []);
        $mapping = [
            'email' => $mappingInput['email'] ?? 'email',
            'phone' => $mappingInput['phone'] ?? 'phone',
            'first_name' => $mappingInput['first_name'] ?? 'first_name',
            'last_name' => $mappingInput['last_name'] ?? 'last_name',
            'company' => $mappingInput['company'] ?? 'company',
            'website' => $mappingInput['website'] ?? 'website',
        ];
        $duplicateMode = $request->input('duplicate_mode', 'skip');
        $contactListId = $request->filled('contact_list_id') && is_numeric($request->contact_list_id) && (int) $request->contact_list_id > 0
            ? (int) $request->contact_list_id
            : null;

        $autoBatchName = null;
        if ($request->input('contact_list_id') === 'auto' || (!$contactListId && $request->input('contact_list_id') !== 'none')) {
            $baseName = pathinfo($rawFile->getClientOriginalName(), PATHINFO_FILENAME);
            $cleanName = ucwords(str_replace(['_', '-'], ' ', preg_replace('/\.csv|\.txt/i', '', $baseName)));
            $autoBatchName = $cleanName ?: 'Uploaded Batch Leads';
        }

        try {
            $stats = $this->importService->importFromCsv(
                Auth::user(),
                $file->getRealPath(),
                $mapping,
                $contactListId,
                $duplicateMode,
                $autoBatchName
            );

            $updatedMsg = isset($stats['updated']) && $stats['updated'] > 0 ? ", Updated: {$stats['updated']}" : '';
            return back()->with('status', "Import completed! Imported: {$stats['imported']}{$updatedMsg}, Duplicates: {$stats['duplicates']}, Suppressed: {$stats['suppressed']}, Invalid: {$stats['invalid']}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    public function paste(Request $request)
    {
        $request->validate([
            'pasted_leads' => ['required', 'string'],
            'contact_list_id' => ['nullable', 'exists:contact_lists,id'],
        ]);

        try {
            $stats = $this->importService->importFromText(
                Auth::user(),
                $request->pasted_leads,
                $request->contact_list_id ? (int) $request->contact_list_id : null
            );

            return back()->with('status', "Pasted leads imported! Added: {$stats['imported']}, Duplicates: {$stats['duplicates']}, Suppressed: {$stats['suppressed']}, Invalid: {$stats['invalid']}");
        } catch (\Throwable $e) {
            return back()->with('error', 'Import failed: ' . $e->getMessage());
        }
    }

    public function createList(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        ContactList::create([
            'user_id' => Auth::id(),
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('status', 'Contact list created successfully.');
    }

    public function updateList(Request $request, ContactList $list)
    {
        abort_unless(Auth::user()->isAdmin() || $list->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $list->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('status', "List '{$list->name}' updated successfully.");
    }

    public function destroyList(ContactList $list)
    {
        abort_unless(Auth::user()->isAdmin() || $list->user_id === Auth::id(), 403);

        $name = $list->name;
        $list->delete();

        return redirect()->route('contacts.index')->with('status', "List '{$name}' deleted.");
    }

    public function clearList(ContactList $list)
    {
        abort_unless(Auth::user()->isAdmin() || $list->user_id === Auth::id(), 403);

        $count = $list->contacts()->count();
        $list->contacts()->detach();

        return back()->with('status', "Removed {$count} contact(s) from list '{$list->name}'.");
    }

    public function deleteListContacts(ContactList $list, Request $request)
    {
        abort_unless(Auth::user()->isAdmin() || $list->user_id === Auth::id(), 403);

        $contactIds = $list->contacts()->pluck('contacts.id');
        $count = $contactIds->count();

        if ($count > 0) {
            \DB::table('contact_list_members')->whereIn('contact_id', $contactIds)->delete();
            Contact::visibleTo(Auth::user())->whereIn('id', $contactIds)->delete();
        }

        if ($request->boolean('delete_list')) {
            $name = $list->name;
            $list->delete();
            return redirect()->route('contacts.index')->with('status', "Permanently deleted batch list '{$name}' and all {$count} contact(s).");
        }

        return redirect()->route('contacts.index')->with('status', "Permanently deleted all {$count} contact(s) from batch '{$list->name}'.");
    }

    public function updateContact(Request $request, Contact $contact)
    {
        abort_unless($contact->isAccessibleBy(Auth::user()), 403);

        $validated = $request->validate([
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
        ]);

        $contact->update($validated);

        return back()->with('status', "Contact '{$contact->email}' updated.");
    }

    public function export(Request $request)
    {
        $query = Contact::visibleTo(Auth::user())->with('lists');

        if ($listId = $request->get('list_id')) {
            $query->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $listId));
            $filename = "contacts_list_" . (int) $listId . "_" . now()->format('Ymd_His') . ".csv";
        } else {
            $filename = "contacts_all_" . now()->format('Ymd_His') . ".csv";
        }

        $contacts = $query->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $sanitizeCsv = static function (?string $value): string {
            $value = (string) $value;
            if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $value;
            }
            return $value;
        };

        $callback = function () use ($contacts, $sanitizeCsv) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Email', 'First Name', 'Last Name', 'Company', 'Website', 'Validation Status', 'Lists', 'Created At']);

            foreach ($contacts as $c) {
                fputcsv($handle, [
                    $sanitizeCsv($c->email),
                    $sanitizeCsv($c->first_name),
                    $sanitizeCsv($c->last_name),
                    $sanitizeCsv($c->company),
                    $sanitizeCsv($c->website),
                    $sanitizeCsv($c->validation_status),
                    $sanitizeCsv($c->lists->pluck('name')->implode(', ')),
                    $c->created_at?->toDateTimeString(),
                ]);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function destroyContact(Contact $contact)
    {
        $user = Auth::user();
        abort_unless($user->isAdmin() || (int) $contact->user_id === (int) $user->id, 403);

        $email = $contact->email;
        $contact->delete();

        return back()->with('status', "Contact '{$email}' deleted.");
    }

    public function show(Contact $contact)
    {
        $user = Auth::user();
        abort_unless($contact->isAccessibleBy($user), 403);

        $contact->load(['lists', 'assignedUser', 'user', 'campaignRecipients.campaign', 'campaignRecipients.mailbox', 'latestWebsiteAudit', 'latestCompetitorAnalysis']);

        $messages = \App\Models\EmailMessage::where('contact_id', $contact->id)
            ->with('mailbox')
            ->orderByDesc('received_at')
            ->get();

        $callLogs = $contact->callLogs()->with('performedBy')->latest()->get();

        $smsMessages = \App\Models\SmsMessage::when(!$user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->where(function ($q) use ($contact) {
                $q->where('contact_id', $contact->id);
                if ($contact->display_phone) {
                    $digits = preg_replace('/[^\d]/', '', $contact->display_phone);
                    if (strlen($digits) >= 7) {
                        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;
                        $q->orWhere('from_number', 'like', "%{$last10}%")
                            ->orWhere('to_number', 'like', "%{$last10}%");
                    }
                }
            })
            ->orderByDesc('created_at')
            ->get();

        $userTz = $user->timezone ?: config('app.timezone', 'Asia/Dhaka');

        return view('contacts.show', compact('contact', 'messages', 'callLogs', 'smsMessages', 'userTz'));
    }

    public function updateTimelineMeta(Request $request, Contact $contact)
    {
        abort_unless($contact->isAccessibleBy(Auth::user()), 403);

        $validated = $request->validate([
            'lead_status' => ['required', 'in:new,in_progress,replied,interested,not_interested,converted,bounced,unsubscribed'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'follow_up_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $contact->update($validated);

        return back()->with('status', 'Lead timeline details updated.');
    }

    public function bulkAction(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'contact_ids' => ['nullable', 'array'],
            'contact_ids.*' => ['integer'],
            'select_all_matching' => ['nullable'],
            'action' => ['required', 'in:move_to_list,add_tag,update_status,suppress,delete,assign_to_user'],
            'target_list_id' => ['nullable', 'exists:contact_lists,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'tag' => ['nullable', 'string', 'max:50'],
            'lead_status' => ['nullable', 'in:new,in_progress,replied,interested,not_interested,converted,bounced,unsubscribed'],
            'list_id' => ['nullable'],
            'call_status' => ['nullable', 'string'],
            'lead_status_filter' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
        ]);

        if ($request->boolean('select_all_matching')) {
            $query = Contact::visibleTo($user);
            if ($request->filled('list_id')) {
                $query->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $request->list_id));
            }
            if ($request->filled('call_status')) {
                $cs = $request->call_status;
                if ($cs === 'uncalled') {
                    $query->whereNull('last_called_at')->where(function ($q) {
                        $q->whereNull('call_disposition')->orWhere('call_disposition', '!=', 'skipped');
                    });
                } elseif ($cs === 'called') {
                    $query->whereNotNull('last_called_at');
                } else {
                    $query->where('call_disposition', $cs);
                }
            }
            if ($request->filled('lead_status_filter')) {
                $query->where('lead_status', $request->lead_status_filter);
            }
            if ($request->filled('search')) {
                $s = $request->search;
                $query->where(function ($q) use ($s) {
                    $q->where('email', 'like', "%{$s}%")
                      ->orWhere('first_name', 'like', "%{$s}%")
                      ->orWhere('last_name', 'like', "%{$s}%")
                      ->orWhere('company', 'like', "%{$s}%")
                      ->orWhere('phone', 'like', "%{$s}%");
                });
            }
            $contacts = $query->get();
        } else {
            $contactIds = $validated['contact_ids'] ?? [];
            if (empty($contactIds)) {
                return back()->with('error', 'No valid contacts selected.');
            }
            $contacts = Contact::visibleTo($user)
                ->whereIn('id', $contactIds)
                ->get();
        }

        if ($contacts->isEmpty()) {
            return back()->with('error', 'No valid contacts found matching selection.');
        }

        $count = $contacts->count();

        switch ($validated['action']) {
            case 'move_to_list':
                if (empty($validated['target_list_id'])) {
                    return back()->with('error', 'Please select a target list.');
                }
                $list = ContactList::when(!$user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
                    ->findOrFail($validated['target_list_id']);
                $list->contacts()->syncWithoutDetaching($contacts->pluck('id')->all());
                return back()->with('status', "{$count} contact(s) added to list '{$list->name}'.");

            case 'add_tag':
                $tag = strtolower(trim((string) ($validated['tag'] ?? '')));
                if ($tag === '') {
                    return back()->with('error', 'Please enter a tag name.');
                }
                foreach ($contacts as $contact) {
                    $tags = $contact->tags ?? [];
                    if (!in_array($tag, $tags, true)) {
                        $tags[] = $tag;
                        $contact->update(['tags' => $tags]);
                    }
                }
                return back()->with('status', "Tag '{$tag}' added to {$count} contact(s).");

            case 'update_status':
                if (empty($validated['lead_status'])) {
                    return back()->with('error', 'Please select a status.');
                }
                Contact::whereIn('id', $contacts->pluck('id'))->update(['lead_status' => $validated['lead_status']]);
                return back()->with('status', "Updated status to '{$validated['lead_status']}' for {$count} contact(s).");

            case 'suppress':
                foreach ($contacts as $contact) {
                    if (!empty($contact->email)) {
                        Suppression::suppress($contact->user_id, $contact->email, 'manual', 'bulk_action');
                    }
                    $contact->update(['lead_status' => 'unsubscribed']);
                }
                return back()->with('status', "{$count} contact(s) added to suppression blocklist.");

            case 'assign_to_user':
                abort_unless($user->isAdmin(), 403);
                $assigneeId = !empty($validated['assigned_to']) ? (int) $validated['assigned_to'] : null;
                Contact::whereIn('id', $contacts->pluck('id'))->update(['assigned_to' => $assigneeId]);
                $assigneeName = $assigneeId ? (\App\Models\User::find($assigneeId)?->name ?? 'Agent') : 'Unassigned';
                return back()->with('status', "{$count} contact(s) assigned to {$assigneeName}.");

            case 'delete':
                $deletable = $user->isAdmin()
                    ? $contacts
                    : $contacts->filter(fn (Contact $c) => (int) $c->user_id === (int) $user->id);

                if ($deletable->isEmpty()) {
                    return back()->with('error', 'You can only delete leads that you uploaded yourself.');
                }

                $ids = $deletable->pluck('id');
                \DB::table('contact_list_members')->whereIn('contact_id', $ids)->delete();
                Contact::whereIn('id', $ids)->delete();
                return back()->with('status', "{$ids->count()} contact(s) permanently deleted.");
        }

        return back();
    }

    /**
     * Admin: Assign an entire Contact List / Batch to a specific Agent (or unassign).
     */
    public function assignListToAgent(Request $request, ContactList $list)
    {
        abort_unless(Auth::user()?->isAdmin(), 403);

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'exists:users,id'],
        ]);

        $assigneeId = !empty($validated['assigned_to']) ? (int) $validated['assigned_to'] : null;
        $contactIds = $list->contacts()->pluck('contacts.id');

        if ($contactIds->isNotEmpty()) {
            Contact::whereIn('id', $contactIds)->update(['assigned_to' => $assigneeId]);
        }

        $assigneeName = $assigneeId ? (\App\Models\User::find($assigneeId)?->name ?? 'Agent') : 'Unassigned';

        return back()->with('status', "Assigned {$contactIds->count()} lead(s) in '{$list->name}' to {$assigneeName}.");
    }
}
