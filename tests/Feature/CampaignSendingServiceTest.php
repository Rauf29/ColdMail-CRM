<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\EmailSend;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Campaigns\CampaignSendingService;
use App\Services\Campaigns\TemplateParserService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\OutgoingMessage;
use App\Services\Mailboxes\SendResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class CampaignSendingServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Mailbox $mailbox;
    private Campaign $campaign;
    private CampaignStep $step1;
    private CampaignStep $step2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $this->mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'outreach@gmail.com',
            'daily_limit_current' => 10,
            'connection_status' => 'connected',
        ]);

        $this->campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'B2B Founders Q4',
            'status' => 'running',
        ]);

        $this->campaign->mailboxes()->attach($this->mailbox->id);

        $this->step1 = CampaignStep::create([
            'campaign_id' => $this->campaign->id,
            'step_number' => 1,
            'subject_template' => 'Intro to {{ company }}',
            'body_template' => 'Hey {{ first_name | there }}, quick pitch.',
            'delay_days' => 0,
        ]);

        $this->step2 = CampaignStep::create([
            'campaign_id' => $this->campaign->id,
            'step_number' => 2,
            'subject_template' => 'Re: Intro to {{ company }}',
            'body_template' => 'Following up on my previous email.',
            'delay_days' => 2,
        ]);
    }

    public function test_it_sends_step_one_locks_mailbox_and_schedules_step_two(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'founder@acme.com',
            'first_name' => 'Arthur',
            'company' => 'Acme Corp',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $this->campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('send')
            ->once()
            ->andReturn(SendResult::successful('provider_msg_123', 'thread_abc'));

        $service = new CampaignSendingService($mockProvider, new TemplateParserService());

        $res = $service->processMailboxQueue($this->mailbox, 5);

        $this->assertEquals('success', $res['status']);
        $this->assertEquals(1, $res['sent']);

        $recipient->refresh();
        $this->assertTrue($recipient->isLockedToMailbox());
        $this->assertEquals($this->mailbox->id, $recipient->mailbox_id);
        $this->assertEquals('in_progress', $recipient->status);
        $this->assertEquals(2, $recipient->current_step_number);
        $this->assertEquals('thread_abc', $recipient->thread_id);
        $this->assertNotNull($recipient->next_step_due_at);

        $this->assertDatabaseHas('email_sends', [
            'campaign_recipient_id' => $recipient->id,
            'campaign_step_id' => $this->step1->id,
            'status' => 'sent',
            'provider_message_id' => 'provider_msg_123',
        ]);
    }

    public function test_priority_due_followups_are_sent_before_new_step_one_leads(): void
    {
        // 1. Existing recipient waiting for follow-up (step 2)
        $lead1 = Contact::create(['user_id' => $this->user->id, 'email' => 'followup@target.com']);
        $followupRecipient = CampaignRecipient::create([
            'campaign_id' => $this->campaign->id,
            'contact_id' => $lead1->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'current_step_number' => 2,
            'next_step_due_at' => now()->subHour(), // overdue
            'thread_id' => 'thread_111',
        ]);

        // 2. New recipient waiting for step 1
        $lead2 = Contact::create(['user_id' => $this->user->id, 'email' => 'newlead@target.com']);
        $newRecipient = CampaignRecipient::create([
            'campaign_id' => $this->campaign->id,
            'contact_id' => $lead2->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        // Expect follow-up email first!
        $mockProvider->shouldReceive('send')
            ->once()
            ->withArgs(function ($mailbox, OutgoingMessage $msg) {
                return $msg->toEmail === 'followup@target.com' && $msg->threadId === 'thread_111';
            })
            ->andReturn(SendResult::successful('msg_followup', 'thread_111'));

        // Expect new lead email second
        $mockProvider->shouldReceive('send')
            ->once()
            ->withArgs(function ($mailbox, OutgoingMessage $msg) {
                return $msg->toEmail === 'newlead@target.com';
            })
            ->andReturn(SendResult::successful('msg_new', 'thread_222'));

        $service = new CampaignSendingService($mockProvider, new TemplateParserService());

        // Process with batch size of 2
        $res = $service->processMailboxQueue($this->mailbox, 2);

        $this->assertEquals(2, $res['sent']);

        $followupRecipient->refresh();
        $this->assertEquals('completed', $followupRecipient->status); // Step 2 was the final step

        $newRecipient->refresh();
        $this->assertEquals('in_progress', $newRecipient->status);
        $this->assertEquals($this->mailbox->id, $newRecipient->mailbox_id);
    }

    public function test_kill_switch_stops_sending(): void
    {
        SystemSetting::set('kill_switch_active', true, 'boolean');

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldNotReceive('send');

        $service = new CampaignSendingService($mockProvider, new TemplateParserService());
        $res = $service->processMailboxQueue($this->mailbox, 5);

        $this->assertEquals('aborted', $res['status']);
    }

    public function test_suppressed_contact_is_aborted_before_sending(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'suppressed@bad.com',
        ]);

        Suppression::suppress($this->user->id, 'suppressed@bad.com', 'unsubscribed');

        $recipient = CampaignRecipient::create([
            'campaign_id' => $this->campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldNotReceive('send');

        $service = new CampaignSendingService($mockProvider, new TemplateParserService());
        $service->processMailboxQueue($this->mailbox, 5);

        $recipient->refresh();
        $this->assertEquals('unsubscribed', $recipient->status);
    }
}
