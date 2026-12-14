<?php

namespace App\Http\Controllers;

use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\OutgoingMessage;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\ContactList;
use App\Models\EmailSend;
use App\Models\EmailTemplate;
use App\Models\Mailbox;
use App\Services\Campaigns\DeliverabilityService;
use App\Services\Campaigns\TemplateParserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CampaignController extends Controller
{
    public function __construct(
        protected TemplateParserService $templateParser,
        protected MailboxProviderInterface $mailProvider
    ) {}

    public function index()
    {
        $campaigns = Campaign::with(['mailboxes', 'steps'])
            ->withCount(['recipients'])
            ->latest()
            ->paginate(15);

        return view('campaigns.index', compact('campaigns'));
    }

    public function create()
    {
        $mailboxes = Mailbox::where('connection_status', 'connected')->get();
        $contactLists = ContactList::withCount('contacts')->with(['contacts' => function ($q) {
            $q->latest()->take(5);
        }])->get();

        // Extract available dynamic variables for each list
        $listVariables = [];
        foreach ($contactLists as $list) {
            $vars = ['email', 'first_name', 'last_name', 'company', 'website'];
            $sampleContact = $list->contacts->first();
            if ($sampleContact && !empty($sampleContact->custom_variables) && is_array($sampleContact->custom_variables)) {
                foreach (array_keys($sampleContact->custom_variables) as $customKey) {
                    if (!in_array($customKey, $vars)) {
                        $vars[] = $customKey;
                    }
                }
            }
            $listVariables[$list->id] = [
                'variables' => $vars,
                'sample' => $sampleContact ? array_merge([
                    'email' => $sampleContact->email,
                    'first_name' => $sampleContact->first_name,
                    'company' => $sampleContact->company,
                ], $sampleContact->custom_variables ?? []) : [],
            ];
        }

        $templates = EmailTemplate::where('user_id', Auth::id())->latest()->get();

        return view('campaigns.create', compact('mailboxes', 'contactLists', 'listVariables', 'templates'));
    }

    public function store(Request $request)
    {
        $userId = Auth::id();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mailboxes' => ['required', 'array', 'min:1'],
            'mailboxes.*' => [
                'required',
                \Illuminate\Validation\Rule::exists('mailboxes', 'id')->where('user_id', $userId),
            ],
            'contact_list_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('contact_lists', 'id')->where('user_id', $userId),
            ],
            'auto_enroll' => ['nullable', 'boolean'],
            'timezone' => ['required', 'string'],
            'is_ai_personalized' => ['nullable', 'boolean'],
            'ai_master_prompt' => ['nullable', 'string', 'max:2000'],
            'ai_service_pitch' => ['nullable', 'string', 'max:255'],
            'ai_tone' => ['nullable', 'string', 'max:50'],
            'sending_window_start' => ['nullable', 'string'],
            'sending_window_end' => ['nullable', 'string'],
            'sending_days' => ['nullable', 'array'],
            // Dynamic steps
            'steps' => ['nullable', 'array', 'min:1'],
            'steps.*.subject' => ['nullable', 'string'],
            'steps.*.subject_b' => ['nullable', 'string'],
            'steps.*.body' => $request->boolean('is_ai_personalized') ? ['nullable', 'string'] : ['required_with:steps', 'string'],
            'steps.*.delay_days' => ['nullable', 'integer', 'min:0'],
            // Legacy fallbacks
            'subject_step1' => ['nullable', 'string'],
            'body_step1' => ['nullable', 'string'],
            'subject_step2' => ['nullable', 'string'],
            'body_step2' => ['nullable', 'string'],
            'delay_step2' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($dnsError = $this->validateWebmailDnsGate($validated['mailboxes'])) {
            return back()->withInput()->withErrors(['mailboxes' => $dnsError]);
        }

        $campaign = Campaign::create([
            'user_id' => Auth::id(),
            'name' => $validated['name'],
            'status' => 'draft',
            'auto_enroll_list_id' => ($request->boolean('auto_enroll') && !empty($validated['contact_list_id'])) ? $validated['contact_list_id'] : null,
            'timezone' => $validated['timezone'],
            'is_ai_personalized' => $request->boolean('is_ai_personalized'),
            'ai_master_prompt' => $validated['ai_master_prompt'] ?? null,
            'ai_service_pitch' => $validated['ai_service_pitch'] ?? null,
            'ai_tone' => $validated['ai_tone'] ?? 'consultative_friendly',
            'sending_window_start' => $validated['sending_window_start'] ?: '09:00:00',
            'sending_window_end' => $validated['sending_window_end'] ?: '17:00:00',
            'sending_days' => !empty($validated['sending_days']) ? array_map('intval', $validated['sending_days']) : [1, 2, 3, 4, 5],
        ]);

        $campaign->mailboxes()->sync($validated['mailboxes']);

        // Check if dynamic steps were submitted
        if (!empty($validated['steps']) && is_array($validated['steps'])) {
            $submittedSteps = array_values($validated['steps']);
            $firstSubject = $submittedSteps[0]['subject'] ?? '';

            foreach ($submittedSteps as $index => $stepData) {
                $stepNumber = $index + 1;
                $subject = !empty($stepData['subject']) ? $stepData['subject'] : ($stepNumber > 1 ? "Re: {$firstSubject}" : '');
                $delayDays = $stepNumber === 1 ? 0 : (int) ($stepData['delay_days'] ?? 3);
                $body = !empty($stepData['body']) ? $stepData['body'] : ($stepNumber === 1
                    ? "Observation regarding {{ company }} (1-to-1 Dynamic AI Generated)"
                    : "Follow-up regarding {{ company }} (1-to-1 Dynamic AI Follow-up)");

                CampaignStep::create([
                    'campaign_id' => $campaign->id,
                    'step_number' => $stepNumber,
                    'subject_template' => $subject,
                    'subject_b_template' => !empty($stepData['subject_b']) ? $stepData['subject_b'] : null,
                    'body_template' => $body,
                    'delay_days' => $delayDays,
                ]);
            }
        } elseif (!empty($validated['body_step1'])) {
            // Legacy fallback
            CampaignStep::create([
                'campaign_id' => $campaign->id,
                'step_number' => 1,
                'subject_template' => $validated['subject_step1'] ?? '',
                'body_template' => $validated['body_step1'],
                'delay_days' => 0,
            ]);

            if (!empty($validated['body_step2'])) {
                CampaignStep::create([
                    'campaign_id' => $campaign->id,
                    'step_number' => 2,
                    'subject_template' => $validated['subject_step2'] ?: ('Re: ' . ($validated['subject_step1'] ?? '')),
                    'body_template' => $validated['body_step2'],
                    'delay_days' => (int) ($validated['delay_step2'] ?? 2),
                ]);
            }
        }

        // Enroll contacts from list if selected (skip phone-only leads without a real email)
        $enrolledCount = 0;
        $skippedNoEmail = 0;
        if (!empty($validated['contact_list_id'])) {
            $list = ContactList::find($validated['contact_list_id']);
            if ($list) {
                foreach ($list->contacts as $contact) {
                    if (!$contact->hasRealEmail()) {
                        $skippedNoEmail++;
                        continue;
                    }
                    CampaignRecipient::firstOrCreate(
                        ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
                        ['status' => 'queued', 'current_step_number' => 1]
                    );
                    $enrolledCount++;
                }
            }
        }

        $statusMsg = 'Campaign created successfully!';
        if ($skippedNoEmail > 0) {
            $statusMsg .= " Enrolled {$enrolledCount} lead(s) with valid emails (skipped {$skippedNoEmail} phone-only lead(s) without email).";
        }

        return redirect()->route('campaigns.show', $campaign)->with('status', $statusMsg);
    }

    public function show(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $campaign->load(['mailboxes', 'steps']);

        $counts = [
            'all' => $campaign->recipients()->count(),
            'drafts' => $campaign->recipients()->whereHas('personalizationDrafts')->count(),
            'queued' => $campaign->recipients()->where('status', 'queued')->count(),
            'in_progress' => $campaign->recipients()->where('status', 'in_progress')->count(),
            'replied' => $campaign->recipients()->where('status', 'replied')->count(),
            'completed' => $campaign->recipients()->where('status', 'completed')->count(),
            'bounced' => $campaign->recipients()->where('status', 'bounced')->count(),
        ];

        $statusFilter = $request->get('status', 'all');

        $recipientsQuery = $campaign->recipients()->with(['contact.latestWebsiteAudit', 'contact.latestCompetitorAnalysis', 'mailbox', 'personalizationDrafts']);

        if ($statusFilter === 'drafts') {
            $recipientsQuery->whereHas('personalizationDrafts');
        } elseif ($statusFilter === 'pending_review') {
            $recipientsQuery->whereHas('personalizationDrafts', fn ($q) => $q->where('review_status', 'pending_review'));
        } elseif ($statusFilter === 'approved') {
            $recipientsQuery->whereHas('personalizationDrafts', fn ($q) => $q->where('review_status', 'approved'));
        } elseif ($statusFilter !== 'all' && in_array($statusFilter, ['queued', 'in_progress', 'replied', 'completed', 'bounced'])) {
            $recipientsQuery->where('status', $statusFilter);
        }

        $recipients = $recipientsQuery
            ->orderByRaw('(SELECT COUNT(*) FROM personalization_drafts WHERE personalization_drafts.campaign_recipient_id = campaign_recipients.id) DESC')
            ->latest()
            ->paginate(50)
            ->withQueryString();
        $contactLists = ContactList::where('user_id', Auth::id())->withCount('contacts')->get();

        // 1-to-1 AI Personalization stats
        $aiStats = [
            'total_drafts' => $campaign->personalizationDrafts()->count(),
            'approved' => $campaign->personalizationDrafts()->where('review_status', 'approved')->count(),
            'pending_review' => $campaign->personalizationDrafts()->where('review_status', 'pending_review')->count(),
            'needs_review' => $campaign->personalizationDrafts()->where('review_status', 'needs_review')->count(),
        ];

        // A/B Subject variant stats
        $abStats = [];
        foreach (['A', 'B'] as $variant) {
            $sent = EmailSend::whereHas('campaignStep', fn ($q) => $q->where('campaign_id', $campaign->id))
                ->where('ab_variant', $variant)
                ->where('status', 'sent')
                ->count();
            $replied = EmailSend::whereHas('campaignStep', fn ($q) => $q->where('campaign_id', $campaign->id))
                ->where('ab_variant', $variant)
                ->where('status', 'sent')
                ->whereHas('campaignRecipient', fn ($q) => $q->where('status', 'replied'))
                ->count();
            if ($sent > 0) {
                $abStats[$variant] = [
                    'sent' => $sent,
                    'replied' => $replied,
                    'rate' => round(($replied / $sent) * 100, 1),
                ];
            }
        }

        return view('campaigns.show', compact('campaign', 'counts', 'statusFilter', 'recipients', 'contactLists', 'abStats', 'aiStats'));
    }

    public function edit(Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $campaign->load(['mailboxes', 'steps']);
        $mailboxes = Mailbox::where('connection_status', 'connected')->get();
        $contactLists = ContactList::withCount('contacts')->with(['contacts' => function ($q) {
            $q->latest()->take(5);
        }])->get();

        // Extract available dynamic variables for each list
        $listVariables = [];
        foreach ($contactLists as $list) {
            $vars = ['email', 'first_name', 'last_name', 'company', 'website'];
            $sampleContact = $list->contacts->first();
            if ($sampleContact && !empty($sampleContact->custom_variables) && is_array($sampleContact->custom_variables)) {
                foreach (array_keys($sampleContact->custom_variables) as $customKey) {
                    if (!in_array($customKey, $vars)) {
                        $vars[] = $customKey;
                    }
                }
            }
            $listVariables[$list->id] = [
                'variables' => $vars,
                'sample' => $sampleContact ? array_merge([
                    'email' => $sampleContact->email,
                    'first_name' => $sampleContact->first_name,
                    'company' => $sampleContact->company,
                ], $sampleContact->custom_variables ?? []) : [],
            ];
        }

        $templates = EmailTemplate::where('user_id', Auth::id())->latest()->get();

        return view('campaigns.edit', compact('campaign', 'mailboxes', 'contactLists', 'listVariables', 'templates'));
    }

    public function update(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);
        $userId = Auth::id();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mailboxes' => ['required', 'array', 'min:1'],
            'mailboxes.*' => [
                'required',
                \Illuminate\Validation\Rule::exists('mailboxes', 'id')->where('user_id', $userId),
            ],
            'auto_enroll_list_id' => [
                'nullable',
                \Illuminate\Validation\Rule::exists('contact_lists', 'id')->where('user_id', $userId),
            ],
            'timezone' => ['required', 'string'],
            'is_ai_personalized' => ['nullable', 'boolean'],
            'ai_master_prompt' => ['nullable', 'string', 'max:2000'],
            'ai_service_pitch' => ['nullable', 'string', 'max:255'],
            'ai_tone' => ['nullable', 'string', 'max:50'],
            'sending_window_start' => ['nullable', 'string'],
            'sending_window_end' => ['nullable', 'string'],
            'sending_days' => ['nullable', 'array'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.subject' => ['nullable', 'string'],
            'steps.*.subject_b' => ['nullable', 'string'],
            'steps.*.body' => $request->boolean('is_ai_personalized') ? ['nullable', 'string'] : ['required', 'string'],
            'steps.*.delay_days' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($dnsError = $this->validateWebmailDnsGate($validated['mailboxes'])) {
            return back()->withInput()->withErrors(['mailboxes' => $dnsError]);
        }

        $campaign->update([
            'name' => $validated['name'],
            'auto_enroll_list_id' => $validated['auto_enroll_list_id'] ?? null,
            'timezone' => $validated['timezone'],
            'is_ai_personalized' => $request->boolean('is_ai_personalized'),
            'ai_master_prompt' => $validated['ai_master_prompt'] ?? null,
            'ai_service_pitch' => $validated['ai_service_pitch'] ?? null,
            'ai_tone' => $validated['ai_tone'] ?? 'consultative_friendly',
            'sending_window_start' => $validated['sending_window_start'] ?: '09:00:00',
            'sending_window_end' => $validated['sending_window_end'] ?: '17:00:00',
            'sending_days' => !empty($validated['sending_days']) ? array_map('intval', $validated['sending_days']) : [1, 2, 3, 4, 5],
        ]);

        $campaign->mailboxes()->sync($validated['mailboxes']);

        // Synchronize steps
        $submittedSteps = array_values($validated['steps']);
        $firstSubject = $submittedSteps[0]['subject'] ?? '';

        foreach ($submittedSteps as $index => $stepData) {
            $stepNum = $index + 1;
            $subject = !empty($stepData['subject']) ? $stepData['subject'] : ($stepNum > 1 ? "Re: {$firstSubject}" : '');
            $subjectB = !empty($stepData['subject_b']) ? $stepData['subject_b'] : null;
            $delay = $stepNum === 1 ? 0 : (int) ($stepData['delay_days'] ?? 3);
            $body = !empty($stepData['body']) ? $stepData['body'] : ($stepNum === 1
                ? "Observation regarding {{ company }} (1-to-1 Dynamic AI Generated)"
                : "Follow-up regarding {{ company }} (1-to-1 Dynamic AI Follow-up)");

            $step = $campaign->steps()->where('step_number', $stepNum)->first();
            if ($step) {
                $step->update([
                    'subject_template' => $subject,
                    'subject_b_template' => $subjectB,
                    'body_template' => $body,
                    'delay_days' => $delay,
                ]);
            } else {
                CampaignStep::create([
                    'campaign_id' => $campaign->id,
                    'step_number' => $stepNum,
                    'subject_template' => $subject,
                    'subject_b_template' => $subjectB,
                    'body_template' => $body,
                    'delay_days' => $delay,
                ]);
            }
        }

        // Remove steps beyond the submitted count
        $campaign->steps()->where('step_number', '>', count($submittedSteps))->delete();

        return redirect()->route('campaigns.show', $campaign)->with('status', 'Campaign updated successfully!');
    }

    public function destroy(Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $name = $campaign->name;
        $campaignId = $campaign->id;

        // Clean up any pending queue jobs for this campaign
        \Illuminate\Support\Facades\DB::table('jobs')
            ->where('payload', 'like', "%\"id\":{$campaignId}%")
            ->delete();

        // Foreign keys with onDelete('cascade') will clean up personalization_drafts & recipients
        $campaign->delete();

        return redirect()->route('campaigns.index')->with('status', "Campaign '{$name}' and all associated AI drafts & leads were permanently deleted.");
    }

    public function toggleStatus(Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        if ($campaign->status === 'running') {
            $campaign->update(['status' => 'paused']);
            $msg = 'Campaign paused.';
        } else {
            $campaign->update(['status' => 'running']);
            $msg = 'Campaign is now running!';
        }

        return back()->with('status', $msg);
    }

    public function enrollList(Request $request, Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'contact_list_id' => ['required', 'exists:contact_lists,id'],
        ]);

        $list = ContactList::where('user_id', Auth::id())->with('contacts')->findOrFail($validated['contact_list_id']);
        $added = 0;
        $skippedNoEmail = 0;

        foreach ($list->contacts as $contact) {
            if (!$contact->hasRealEmail()) {
                $skippedNoEmail++;
                continue;
            }
            $rec = CampaignRecipient::firstOrCreate(
                ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
                ['status' => 'queued', 'current_step_number' => 1]
            );
            if ($rec->wasRecentlyCreated) {
                $added++;
            }
        }

        $msg = "{$added} new lead(s) from '{$list->name}' enrolled into this campaign.";
        if ($skippedNoEmail > 0) {
            $msg .= " Skipped {$skippedNoEmail} phone-only lead(s) without email.";
        }

        return back()->with('status', $msg);
    }

    public function sendTest(Request $request)
    {
        $validated = $request->validate([
            'mailbox_id' => ['required', 'exists:mailboxes,id'],
            'recipient_email' => ['required', 'email'],
            'subject' => ['required', 'string'],
            'body' => ['required', 'string'],
        ]);

        $mailbox = Mailbox::findOrFail($validated['mailbox_id']);

        $mockVariables = [
            'email' => $validated['recipient_email'],
            'first_name' => 'Alex',
            'last_name' => 'Morgan',
            'company' => 'Acme Dental',
            'website' => 'https://acmedental.test',
        ];

        $renderedSubject = '[TEST PREVIEW] ' . $this->templateParser->parse($validated['subject'], $mockVariables);
        $renderedBody = $this->templateParser->parse($validated['body'], $mockVariables);

        if (!empty($mailbox->signature)) {
            $renderedBody .= "\n\n" . $mailbox->signature;
        }

        $outgoing = new OutgoingMessage(
            toEmail: $validated['recipient_email'],
            toName: 'Test Recipient',
            subject: $renderedSubject,
            bodyHtml: $renderedBody,
            rfcMessageId: EmailSend::generateRfcMessageId(),
        );

        $result = $this->mailProvider->send($mailbox, $outgoing);

        if ($result->success) {
            return back()->with('status', "Test email delivered successfully to {$validated['recipient_email']} from {$mailbox->email_address}!");
        }

        return back()->with('error', "Failed to send test email: " . ($result->errorMessage ?? 'Unknown error'));
    }

    public function duplicate(Campaign $campaign)
    {
        abort_unless($campaign->user_id === Auth::id(), 403);

        $copy = $campaign->replicate();
        $copy->name = 'Copy of ' . $campaign->name;
        $copy->status = 'draft';
        $copy->save();

        $copy->mailboxes()->sync($campaign->mailboxes()->pluck('mailboxes.id')->all());

        foreach ($campaign->steps()->orderBy('step_number')->get() as $step) {
            $stepCopy = $step->replicate();
            $stepCopy->campaign_id = $copy->id;
            $stepCopy->save();
        }

        return redirect()->route('campaigns.edit', $copy)->with('status', "Campaign duplicated as '{$copy->name}'.");
    }

    public function checkDeliverability(Request $request, DeliverabilityService $deliverability)
    {
        $validated = $request->validate([
            'subject' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:20000'],
            'variables' => ['nullable', 'array'],
        ]);

        $report = $deliverability->analyzeContent(
            $validated['subject'] ?? '',
            $validated['body'],
            $validated['variables'] ?? []
        );

        return response()->json($report);
    }

    protected function validateWebmailDnsGate(array $mailboxIds): ?string
    {
        if (app()->runningUnitTests() && !app()->bound('test.enforce_dns_gate')) {
            return null;
        }

        $deliverability = app(DeliverabilityService::class);
        $webmailBoxes = Mailbox::whereIn('id', $mailboxIds)
            ->whereIn('provider', ['webmail', 'smtp'])
            ->get();

        foreach ($webmailBoxes as $mbox) {
            $dns = $deliverability->checkDomainDns($mbox->email_address);
            $missing = [];
            if (!($dns['mx']['passed'] ?? false)) $missing[] = 'MX';
            if (!($dns['spf']['passed'] ?? false)) $missing[] = 'SPF';
            if (!($dns['dmarc']['passed'] ?? false)) $missing[] = 'DMARC';

            if (!empty($missing)) {
                return "Webmail {$mbox->email_address} failed DNS Gate (missing: " . implode(', ', $missing) . "). Fix DNS records before adding to campaigns.";
            }
        }

        return null;
    }
}
