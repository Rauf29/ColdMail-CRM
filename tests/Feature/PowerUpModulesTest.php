<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\EmailMessage;
use App\Models\EmailSend;
use App\Models\EmailTemplate;
use App\Models\Mailbox;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Campaigns\CampaignSendingService;
use App\Services\Campaigns\DeliverabilityService;
use App\Services\Contacts\ContactImportService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class PowerUpModulesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'gmail',
            'email_address' => 'outreach@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 15,
            'daily_limit_target' => 30,
        ]);
    }

    public function test_templates_crud_and_ownership(): void
    {
        $res = $this->actingAs($this->user)->post(route('templates.store'), [
            'name' => 'Dentist Pitch',
            'category' => 'Local Biz',
            'subject' => 'Quick question for {{ company }}',
            'body' => 'Hi {{ first_name }}, wanted to share an idea.',
        ]);
        $res->assertRedirect();

        $tpl = EmailTemplate::where('name', 'Dentist Pitch')->first();
        $this->assertNotNull($tpl);

        $this->actingAs($this->user)->get(route('templates.index'))
            ->assertStatus(200)
            ->assertSee('Dentist Pitch');

        $other = User::factory()->create();
        $this->actingAs($other)->delete(route('templates.destroy', $tpl))->assertStatus(403);

        $this->actingAs($this->user)->delete(route('templates.destroy', $tpl))->assertRedirect();
        $this->assertDatabaseMissing('email_templates', ['id' => $tpl->id]);
    }

    public function test_duplicate_campaign_clones_steps_and_mailboxes(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Original SaaS',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $campaign->mailboxes()->attach($this->mailbox->id);

        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Subject A',
            'subject_b_template' => 'Subject B',
            'body_template' => 'Body 1',
            'delay_days' => 0,
        ]);

        $res = $this->actingAs($this->user)->post(route('campaigns.duplicate', $campaign));
        $res->assertRedirect();

        $copy = Campaign::where('name', 'Copy of Original SaaS')->first();
        $this->assertNotNull($copy);
        $this->assertEquals('draft', $copy->status);
        $this->assertEquals(1, $copy->steps()->count());
        $this->assertEquals('Subject B', $copy->steps()->first()->subject_b_template);
        $this->assertEquals(1, $copy->mailboxes()->count());
    }

    public function test_deliverability_service_flags_spam_and_broken_variables(): void
    {
        $service = new DeliverabilityService();
        $report = $service->analyzeContent(
            'URGENT FREE ACT NOW!!',
            'Click here https://a.com https://b.com https://c.com {{ unknown_var',
            ['email', 'first_name', 'company']
        );

        $this->assertLessThan(65, $report['score']);
        $this->assertNotEmpty($report['findings']);

        $res = $this->actingAs($this->user)->postJson(route('campaigns.check-deliverability'), [
            'subject' => 'Quick question about {{ company }}',
            'body' => 'Hi {{ first_name }}, noticed your clinic in Austin. Open to a quick chat?',
            'variables' => ['email', 'first_name', 'company'],
        ]);
        $res->assertStatus(200)->assertJsonPath('score', 100)->assertJsonPath('grade', 'A');
    }

    public function test_gemini_ai_writer_and_reply_suggester(): void
    {
        SystemSetting::set('gemini_api_key', 'test-gemini-key', 'string');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => '{"subject":"Idea for {{ company }}","body":"{Hi|Hey} {{ first_name }}, quick note."}']]]
                    ]]
                ], 200)
                ->push([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => 'Sounds great! Does Tuesday at 2pm work?']]]
                    ]]
                ], 200),
        ]);

        $res1 = $this->actingAs($this->user)->postJson(route('ai.generate-sequence'), [
            'offer' => 'SEO Services',
            'audience' => 'Dentists',
            'variables' => ['first_name', 'company'],
        ]);
        $res1->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('subject', 'Idea for {{ company }}');

        $res2 = $this->actingAs($this->user)->postJson(route('ai.suggest-reply'), [
            'subject' => 'Re: SEO',
            'body' => 'Yes, send me some times.',
        ]);
        $res2->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('reply', 'Sounds great! Does Tuesday at 2pm work?');
    }

    public function test_ab_subject_testing_records_variant_on_send(): void
    {
        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('send')->andReturn(new SendResult(
            success: true,
            providerMessageId: 'prov-ab-1',
            threadId: 'th-ab-1'
        ));
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'AB Test Campaign',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $campaign->mailboxes()->attach($this->mailbox->id);

        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Subject Variant A',
            'subject_b_template' => 'Subject Variant B',
            'body_template' => 'Hello {{ first_name }}',
            'delay_days' => 0,
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'ab@client.test',
            'first_name' => 'Alex',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        app(CampaignSendingService::class)->processMailboxQueue($this->mailbox, 5);

        $send = EmailSend::where('campaign_recipient_id', $recipient->id)->first();
        $this->assertNotNull($send);
        $this->assertContains($send->ab_variant, ['A', 'B']);
    }

    public function test_csv_duplicate_update_and_auto_enroll_running_campaign(): void
    {
        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Auto List']);
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Always-On Outreach',
            'status' => 'running',
            'auto_enroll_list_id' => $list->id,
            'timezone' => 'UTC',
        ]);

        Contact::create([
            'user_id' => $this->user->id,
            'email' => 'existing@lead.com',
            'first_name' => 'OldName',
        ]);

        $tmpCsv = tempnam(sys_get_temp_dir(), 'csv_');
        file_put_contents($tmpCsv, "email,first_name,city\nexisting@lead.com,NewName,Austin\nfresh@lead.com,Sarah,Dallas\n");

        $stats = app(ContactImportService::class)->importFromCsv(
            $this->user,
            $tmpCsv,
            ['email' => 'email', 'first_name' => 'first_name'],
            $list->id,
            'update'
        );
        unlink($tmpCsv);

        $this->assertEquals(1, $stats['imported']);
        $this->assertEquals(1, $stats['updated']);

        $existing = Contact::where('email', 'existing@lead.com')->first();
        $this->assertEquals('NewName', $existing->first_name);
        $this->assertEquals(['city' => 'Austin'], $existing->custom_variables);

        // Both contacts should be auto-enrolled into the running campaign
        $this->assertEquals(2, CampaignRecipient::where('campaign_id', $campaign->id)->count());
    }

    public function test_unibox_direct_reply_and_lead_stage_update(): void
    {
        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('send')->once()->andReturn(new SendResult(
            success: true,
            providerMessageId: 'reply-msg-99',
            threadId: 'th-100'
        ));
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'prospect@corp.test',
            'first_name' => 'Sam',
        ]);

        $msg = EmailMessage::create([
            'mailbox_id' => $this->mailbox->id,
            'contact_id' => $contact->id,
            'provider_message_id' => 'in-100',
            'thread_id' => 'th-100',
            'rfc_message_id' => '<in-100@corp.test>',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'is_read' => false,
            'from_email' => 'prospect@corp.test',
            'to_email' => $this->mailbox->email_address,
            'subject' => 'Re: Intro',
            'body_snippet' => 'Tell me more!',
            'received_at' => now(),
        ]);

        $this->actingAs($this->user)->post(route('replies.stage', $msg), [
            'lead_status' => 'interested',
            'notes' => 'Wants call next week',
        ])->assertRedirect();

        $contact->refresh();
        $this->assertEquals('interested', $contact->lead_status);
        $this->assertEquals('Wants call next week', $contact->notes);

        $this->actingAs($this->user)->post(route('replies.reply', $msg), [
            'reply_body' => 'Happy to chat Tuesday!',
        ])->assertRedirect();

        $this->assertTrue($msg->fresh()->is_read);
        $this->assertDatabaseHas('email_messages', [
            'direction' => 'outgoing',
            'to_email' => 'prospect@corp.test',
            'thread_id' => 'th-100',
        ]);
    }

    public function test_contacts_bulk_actions_and_dashboard_range(): void
    {
        $c1 = Contact::create(['user_id' => $this->user->id, 'email' => 'b1@test.com']);
        $c2 = Contact::create(['user_id' => $this->user->id, 'email' => 'b2@test.com']);

        $this->actingAs($this->user)->post(route('contacts.bulk'), [
            'contact_ids' => [$c1->id, $c2->id],
            'action' => 'add_tag',
            'tag' => 'vip-lead',
        ])->assertRedirect();

        $this->assertContains('vip-lead', $c1->fresh()->tags);

        $this->actingAs($this->user)->post(route('contacts.bulk'), [
            'contact_ids' => [$c1->id],
            'action' => 'update_status',
            'lead_status' => 'converted',
        ])->assertRedirect();

        $this->assertEquals('converted', $c1->fresh()->lead_status);

        $this->actingAs($this->user)->get(route('dashboard', ['range' => 30]))
            ->assertStatus(200)
            ->assertSee('Last 30 Days');
    }
}
