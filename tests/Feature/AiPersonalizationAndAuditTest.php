<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\Mailbox;
use App\Models\PersonalizationDraft;
use App\Models\User;
use App\Models\WebsiteAudit;
use App\Services\Ai\GeminiPersonalizationService;
use App\Services\Ai\GoogleLocalFinderService;
use App\Services\Ai\PersonalizationOrchestrator;
use App\Services\Ai\WebsiteAuditService;
use App\Services\Campaigns\CampaignSendingService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiPersonalizationAndAuditTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-19 11:00:00', 'Asia/Dhaka'));
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_website_audit_service_ssrf_protection_blocks_private_and_loopback_ips(): void
    {
        $service = new WebsiteAuditService();

        // Must reject localhost / private IPs
        $this->assertFalse($service->isSafePublicHost('localhost'));
        $this->assertFalse($service->isSafePublicHost('127.0.0.1'));
        $this->assertFalse($service->isPublicIp('127.0.0.1'));
        $this->assertFalse($service->isPublicIp('10.0.0.1'));
        $this->assertFalse($service->isPublicIp('192.168.1.1'));
        $this->assertFalse($service->isPublicIp('172.16.0.5'));
        $this->assertFalse($service->isPublicIp('169.254.169.254'));

        // Public IPs must pass
        $this->assertTrue($service->isPublicIp('8.8.8.8'));
        $this->assertTrue($service->isPublicIp('1.1.1.1'));

        // Auditing private URL returns security error
        $result = $service->auditUrl('http://127.0.0.1:3306');
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('SSRF Protection', $result['error']);
    }

    public function test_website_audit_inspects_html_and_detects_seo_issues(): void
    {
        $service = new WebsiteAuditService();

        Http::fake([
            'https://austinsmilesdental.com*' => Http::response(
                '<!DOCTYPE html><html><head><title>Austin Smiles Dental</title></head><body><p>Welcome to our dental clinic</p><script src="/wp-content/themes/theme.js"></script></body></html>',
                200
            ),
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.robert@austinsmilesdental.com',
            'first_name' => 'Robert',
            'company' => 'Austin Smiles Dental',
            'website' => 'https://austinsmilesdental.com',
        ]);

        $audit = $service->auditContact($contact, true);

        $this->assertNotNull($audit);
        $this->assertEquals('WordPress', $audit->cms);
        $this->assertTrue($audit->missing_meta_desc); // missing meta desc
        $this->assertTrue($audit->missing_h1); // missing h1
        $this->assertEquals('Austin Smiles Dental', $audit->title_tag);
        $this->assertStringContainsString('homepage is currently missing an SEO meta description', $audit->audit_summary);

        // Check caching: second call returns same audit without new HTTP request
        $cached = $service->auditContact($contact, false);
        $this->assertEquals($audit->id, $cached->id);
    }

    public function test_google_local_finder_calculates_composite_score_and_excludes_lead(): void
    {
        $service = new GoogleLocalFinderService();

        // 1. Scoring calculation: higher reviews and ratings give higher authority
        $highAuthority = ['rating' => 4.9, 'review_count' => 340];
        $newcomer = ['rating' => 5.0, 'review_count' => 1];

        $highScore = $service->calculateCompetitorScore($highAuthority, 0); // Rank 1
        $newcomerScore = $service->calculateCompetitorScore($newcomer, 1); // Rank 2

        $this->assertGreaterThan($newcomerScore, $highScore);

        // 2. Lead exclusion: ensure lead's own business is not treated as a competitor
        $this->assertTrue($service->isLeadBusiness('Austin Smiles Dental', 'https://austinsmiles.com', 'Austin Smiles Dental', 'https://austinsmiles.com'));
        $this->assertTrue($service->isLeadBusiness('Austin Smiles', null, 'Austin Smiles Dental Clinic', null));
        $this->assertFalse($service->isLeadBusiness('Austin Dental Care', 'https://austindentalcare.com', 'Austin Smiles Dental', 'https://austinsmiles.com'));
    }

    public function test_gemini_personalization_validates_output_and_catches_mismatches(): void
    {
        $service = new GeminiPersonalizationService();

        // Valid output passing criteria
        $validData = [
            'subject' => 'Quick observation on Austin Smiles',
            'opening_hook' => 'While researching dental practices in Austin, noticed Austin Dental Care has set a strong review benchmark.',
            'opportunity_angle' => 'Noticed your mobile load time clocked around 3.8s in our test.',
            'cta' => 'Open to a quick 2-minute video on this?',
            'full_body' => 'Hi Dr. Robert, while researching dental practices in Austin, noticed Austin Dental Care has set a strong benchmark with 300+ reviews. In our test, noticed your mobile load clocked around 3.8s which could be affecting your search traffic. Open to a quick 2-minute video showing where visitors drop off?',
            'referenced_competitor' => 'Austin Dental Care',
            'referenced_audit_issue' => 'mobile speed',
        ];

        $competitor = new \App\Models\CompetitorAnalysis([
            'competitor_name' => 'Austin Dental Care',
        ]);

        $res = $service->validateGeminiOutput($validData, $competitor, null);
        $this->assertTrue($res['passed']);

        // Mismatched competitor name triggers validation failure
        $mismatchedData = $validData;
        $mismatchedData['referenced_competitor'] = 'Totally Fake Clinic That Does Not Exist';
        $resMismatch = $service->validateGeminiOutput($mismatchedData, $competitor, null);
        $this->assertFalse($resMismatch['passed']);
        $this->assertStringContainsString('Competitor name mismatch', $resMismatch['notes']);
    }

    public function test_personalization_orchestrator_creates_and_approves_drafts(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Dental AI Campaign',
            'status' => 'draft',
            'timezone' => 'America/Chicago',
            'is_ai_personalized' => true,
            'ai_service_pitch' => 'Local SEO and Mobile Speed',
            'ai_tone' => 'consultative_friendly',
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.john@example.com',
            'first_name' => 'John',
            'company' => 'Apex Smile Clinic',
            'website' => 'https://apexsmileclinic.com',
            'custom_variables' => [
                'city' => 'Austin, TX',
                'competitor_name' => 'Austin Dental Care',
                'competitor_reviews' => '340',
            ],
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $orchestrator = app(PersonalizationOrchestrator::class);
        $draft = $orchestrator->orchestrateRecipient($recipient, $campaign, 1);

        $this->assertNotNull($draft);
        $this->assertEquals($campaign->id, $draft->campaign_id);
        $this->assertEquals($contact->id, $draft->contact_id);
        $this->assertNotEmpty($draft->subject);
        $this->assertNotEmpty($draft->body);

        // Approve draft
        $draft->approve();
        $this->assertTrue($draft->fresh()->isApproved());
    }

    public function test_campaign_sending_service_uses_approved_ai_draft_when_ai_mode_is_active(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@agency.com',
            'provider' => 'smtp',
            'connection_status' => 'connected',
            'effective_daily_limit' => 50,
            'health_score' => 100,
        ]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Live AI Campaign',
            'status' => 'running',
            'timezone' => 'Asia/Dhaka',
            'is_ai_personalized' => true,
            'sending_window_start' => '00:00:00',
            'sending_window_end' => '23:59:59',
            'sending_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);

        $campaign->mailboxes()->attach($mailbox->id);

        $step = CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Generic Subject {{ company }}',
            'body_template' => 'Generic Template Body',
            'delay_days' => 0,
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'prospect@targetdomain.com',
            'first_name' => 'Alice',
            'company' => 'Target Dental',
            'timezone' => 'Asia/Dhaka',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $mailbox->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        // Create approved 1-to-1 personalized draft
        PersonalizationDraft::create([
            'campaign_id' => $campaign->id,
            'campaign_recipient_id' => $recipient->id,
            'contact_id' => $contact->id,
            'step_number' => 1,
            'subject' => 'Bespoke Observation on Target Dental',
            'body' => 'Hi Alice, noticed your Austin clinic is ranking #6 on Google Maps while Austin Dental Care is pulling top traffic.',
            'review_status' => 'approved',
            'validation_passed' => true,
            'approved_at' => now(),
        ]);

        // Mock mail provider to intercept outgoing message
        $mockProvider = $this->createMock(MailboxProviderInterface::class);
        $mockProvider->expects($this->once())
            ->method('send')
            ->with(
                $this->anything(),
                $this->callback(function ($outgoingMessage) {
                    // MUST send the approved 1-to-1 AI personalized subject and body!
                    return $outgoingMessage->subject === 'Bespoke Observation on Target Dental'
                        && (str_contains($outgoingMessage->bodyHtml, 'ranking #6 on Google Maps')
                            || str_contains($outgoingMessage->bodyText, 'ranking #6 on Google Maps'));
                })
            )
            ->willReturn(SendResult::successful('provider-msg-id-123', 'thread-123'));

        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $sendingService = app(CampaignSendingService::class);
        $sent = $sendingService->sendNextStep($recipient, $mailbox);

        $this->assertTrue($sent);
        $this->assertDatabaseHas('email_sends', [
            'campaign_recipient_id' => $recipient->id,
            'status' => 'sent',
        ]);
    }

    public function test_ai_campaign_never_sends_without_approved_draft(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender-guard@agency.com',
            'provider' => 'smtp',
            'connection_status' => 'connected',
            'effective_daily_limit' => 50,
            'health_score' => 100,
        ]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'AI Campaign Guard Test',
            'status' => 'running',
            'timezone' => 'Asia/Dhaka',
            'is_ai_personalized' => true,
            'sending_window_start' => '00:00:00',
            'sending_window_end' => '23:59:59',
            'sending_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);

        $campaign->mailboxes()->attach($mailbox->id);

        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Generic Fallback Subject',
            'body_template' => 'Generic Fallback Body',
            'delay_days' => 0,
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'unapproved@client.com',
            'first_name' => 'Bob',
            'company' => 'Bob Dental',
            'timezone' => 'Asia/Dhaka',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $mailbox->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        // Draft is created but still 'pending_review' (NOT approved yet)
        PersonalizationDraft::create([
            'campaign_id' => $campaign->id,
            'campaign_recipient_id' => $recipient->id,
            'contact_id' => $contact->id,
            'step_number' => 1,
            'subject' => 'Unapproved Subject',
            'body' => 'Unapproved Body',
            'review_status' => 'pending_review',
            'validation_passed' => true,
        ]);

        $mockProvider = $this->createMock(MailboxProviderInterface::class);
        $mockProvider->expects($this->never())->method('send');
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $sendingService = app(CampaignSendingService::class);
        $sent = $sendingService->sendNextStep($recipient, $mailbox);

        // MUST be held in queue - do NOT send generic template!
        $this->assertFalse($sent);
        $this->assertDatabaseMissing('email_sends', [
            'campaign_recipient_id' => $recipient->id,
        ]);
        $this->assertEquals('queued', $recipient->fresh()->status);
    }

    public function test_sent_email_contains_visible_unsubscribe_in_body_and_headers(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender-unsub@agency.com',
            'provider' => 'smtp',
            'connection_status' => 'connected',
            'effective_daily_limit' => 50,
            'health_score' => 100,
        ]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Unsubscribe Visibility Test',
            'status' => 'running',
            'timezone' => 'Asia/Dhaka',
            'is_ai_personalized' => false,
            'sending_window_start' => '00:00:00',
            'sending_window_end' => '23:59:59',
            'sending_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);

        $campaign->mailboxes()->attach($mailbox->id);

        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Hello {{ first_name }}',
            'body_template' => 'Hi {{ first_name }}, wanted to connect.',
            'delay_days' => 0,
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'compliance@prospect.com',
            'first_name' => 'Charlie',
            'company' => 'Charlie Corp',
            'timezone' => 'Asia/Dhaka',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $mailbox->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = $this->createMock(MailboxProviderInterface::class);
        $mockProvider->expects($this->once())
            ->method('send')
            ->with(
                $this->anything(),
                $this->callback(function ($outgoingMessage) use ($contact) {
                    // MUST contain visible unsubscribe link in HTML and plain text
                    $hasVisibleHtml = str_contains($outgoingMessage->bodyHtml, 'unsubscribe here')
                        && str_contains($outgoingMessage->bodyHtml, '/unsubscribe/' . $contact->unsubscribe_token);

                    $hasVisibleText = str_contains($outgoingMessage->bodyText, 'unsubscribe here:')
                        && str_contains($outgoingMessage->bodyText, '/unsubscribe/' . $contact->unsubscribe_token);

                    $hasHeaders = isset($outgoingMessage->headers['List-Unsubscribe'])
                        && isset($outgoingMessage->headers['List-Unsubscribe-Post']);

                    return $hasVisibleHtml && $hasVisibleText && $hasHeaders;
                })
            )
            ->willReturn(SendResult::successful('provider-id-999', 'thread-999'));

        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $sendingService = app(CampaignSendingService::class);
        $sent = $sendingService->sendNextStep($recipient, $mailbox);

        $this->assertTrue($sent);
    }

    public function test_get_unsubscribe_shows_confirmation_and_does_not_suppress_until_post(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'scanner-target@corp.com',
            'first_name' => 'David',
            'lead_status' => 'new',
        ]);

        $token = $contact->unsubscribe_token;

        // 1. Antivirus / Security Scanner sends HTTP GET request:
        // MUST NOT unsubscribe! Must show confirmation view.
        $getResponse = $this->get(route('unsubscribe', $token));
        $getResponse->assertStatus(200);
        $getResponse->assertViewIs('public.confirm_unsubscribe');

        $this->assertEquals('new', $contact->fresh()->lead_status);
        $this->assertFalse(\App\Models\Suppression::isSuppressed($this->user->id, $contact->email));

        // 2. Human clicks "Confirm & Unsubscribe" button (sends POST) or RFC 8058 One-Click:
        $postResponse = $this->post(route('unsubscribe', $token));
        $postResponse->assertStatus(200);

        $this->assertEquals('unsubscribed', $contact->fresh()->lead_status);
        $this->assertTrue(\App\Models\Suppression::isSuppressed($this->user->id, $contact->email));

        // 3. Subsequent GET request shows "Already Unsubscribed" view:
        $secondGet = $this->get(route('unsubscribe', $token));
        $secondGet->assertStatus(200);
        $secondGet->assertViewIs('public.unsubscribed');
        $secondGet->assertSee('Already Unsubscribed');
    }

    public function test_ai_validation_catches_hallucinations_on_fast_site(): void
    {
        $service = app(GeminiPersonalizationService::class);

        $audit = new WebsiteAudit([
            'url' => 'https://example-fast-dentist.com',
            'load_time_seconds' => 0.8,
            'load_speed_grade' => 'fast',
            'missing_meta_desc' => false,
            'missing_h1' => false,
            'mobile_viewport' => true,
        ]);

        // AI draft falsely claims site is slow:
        $dataWithHallucination = [
            'body' => 'Hi John, I noticed your website has very slow load speed and takes forever to load.',
        ];

        $validation = $service->validateGeminiOutput($dataWithHallucination, null, $audit);
        $this->assertFalse($validation['passed']);
        $this->assertStringContainsString('Hallucination Alert', $validation['notes']);
        $this->assertEquals('HIGH', $validation['hallucination_risk']);
    }
}
