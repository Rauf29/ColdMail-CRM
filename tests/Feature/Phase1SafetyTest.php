<?php

namespace Tests\Feature;

use App\Models\BounceEvent;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\User;
use App\Services\Campaigns\CampaignSendingService;
use App\Services\Campaigns\DeliverabilityService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Mailboxes\SendResult;
use App\Services\Notifications\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class Phase1SafetyTest extends TestCase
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
            'email_address' => 'safety@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);
    }

    public function test_sync_detects_hard_bounce_suppresses_and_auto_pauses_over_threshold(): void
    {
        // Seed 5 sends today so bounce rate (1/5 = 20%) exceeds 4% threshold
        $this->mailbox->todayStats()->update(['sent_new' => 5]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Bounce Test',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'badlead@invalid-domain.test',
        ]);
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'thread_id' => 'th-bounce-1',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('syncReplies')->once()->andReturn([
            'success' => true,
            'messages' => [[
                'provider_message_id' => 'dsn-msg-1',
                'thread_id' => 'th-bounce-1',
                'from' => 'Mail Delivery Subsystem <mailer-daemon@googlemail.com>',
                'subject' => 'Delivery Status Notification (Failure)',
                'snippet' => '550 5.1.1 The email account badlead@invalid-domain.test does not exist.',
            ]],
        ]);
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $mockAlert = Mockery::mock(AlertService::class);
        $mockAlert->shouldReceive('sendMailboxAlert')
            ->once()
            ->with('safety@agency.test', 'auto_paused', Mockery::any())
            ->andReturn(['telegram' => true, 'discord' => false]);
        $this->app->instance(AlertService::class, $mockAlert);

        $this->artisan('mailboxes:sync')->assertExitCode(0);

        $this->assertDatabaseHas('email_messages', [
            'provider_message_id' => 'dsn-msg-1',
            'classification' => 'bounce',
        ]);
        $this->assertEquals(1, BounceEvent::where('recipient_email', 'badlead@invalid-domain.test')->where('bounce_type', 'hard')->count());
        $this->assertEquals('bounced', $recipient->fresh()->status);
        $this->assertEquals('bounced', $contact->fresh()->lead_status);
        $this->assertTrue(Suppression::isSuppressed($this->user->id, 'badlead@invalid-domain.test'));
        $this->assertEquals('paused', $this->mailbox->fresh()->connection_status);
    }

    public function test_invalid_grant_on_send_flags_mailbox_and_sends_alert(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Error Alert Test',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Hi',
            'body_template' => 'Body',
            'delay_days' => 0,
        ]);
        $contact = Contact::create(['user_id' => $this->user->id, 'email' => 'ok@client.test']);
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('send')->once()->andReturn(new SendResult(
            success: false,
            errorCode: '401',
            errorMessage: 'invalid_grant: Token has been expired or revoked.'
        ));
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $mockAlert = Mockery::mock(AlertService::class);
        $mockAlert->shouldReceive('sendMailboxAlert')
            ->once()
            ->with('safety@agency.test', 'needs_reauth', Mockery::any())
            ->andReturn(['telegram' => true, 'discord' => false]);
        $this->app->instance(AlertService::class, $mockAlert);

        $sent = app(CampaignSendingService::class)->sendNextStep($recipient, $this->mailbox);

        $this->assertFalse($sent);
        $this->assertEquals('needs_reauth', $this->mailbox->fresh()->connection_status);
        $this->assertEquals(1, $this->mailbox->todayStats()->errors);
    }

    public function test_mailbox_health_score_reflects_status_bounces_and_errors(): void
    {
        $this->assertEquals(100, $this->mailbox->health_score);

        $this->mailbox->todayStats()->update([
            'sent_new' => 20,
            'bounced' => 2, // 10% -> -40
            'errors' => 2,  // -10
        ]);
        $this->mailbox->update(['connection_status' => 'rate_limited']); // -40

        $this->assertLessThanOrEqual(20, $this->mailbox->fresh()->health_score);
    }

    public function test_webmail_dns_gate_blocks_campaign_with_missing_dns_records(): void
    {
        $webmail = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'webmail',
            'email_address' => 'outreach@unverified-domain.test',
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'smtp_username' => 'outreach@unverified-domain.test',
            'encrypted_smtp_password' => 'pass',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $this->app->instance('test.enforce_dns_gate', true);
        $mockDeliv = Mockery::mock(DeliverabilityService::class);
        $mockDeliv->shouldReceive('checkDomainDns')
            ->once()
            ->with('outreach@unverified-domain.test')
            ->andReturn([
                'domain' => 'unverified-domain.test',
                'mx' => ['passed' => true, 'detail' => 'mx.hostinger.com'],
                'spf' => ['passed' => false, 'detail' => 'Missing SPF'],
                'dmarc' => ['passed' => false, 'detail' => 'Missing DMARC'],
                'score' => 30,
            ]);
        $this->app->instance(DeliverabilityService::class, $mockDeliv);

        $response = $this->actingAs($this->user)->post(route('campaigns.store'), [
            'name' => 'Blocked Webmail Campaign',
            'timezone' => 'UTC',
            'mailboxes' => [$webmail->id],
            'steps' => [
                ['subject' => 'Hi', 'body' => 'Body', 'delay_days' => 0],
            ],
        ]);

        $response->assertSessionHasErrors('mailboxes');
        $this->assertDatabaseMissing('campaigns', ['name' => 'Blocked Webmail Campaign']);
    }
}
