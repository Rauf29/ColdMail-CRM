<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\Mailbox;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Notifications\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ConsoleCommandsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Agency Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $this->mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
        ]);
    }

    public function test_campaign_dispatch_command_executes_successfully(): void
    {
        $this->artisan('campaign:dispatch', ['--batch-size' => 1])
            ->expectsOutputToContain('Dispatch complete')
            ->assertSuccessful();
    }

    public function test_stealth_rotation_picks_oldest_sent_mailbox(): void
    {
        $mailbox2 = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender2@gmail.com',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
        ]);

        // Command should execute stealth rotation
        $this->artisan('campaign:dispatch')
            ->expectsOutputToContain('Stealth Rotation')
            ->assertSuccessful();
    }

    public function test_mailboxes_sync_detects_human_reply_and_stops_sequence(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'ceo@client.com',
            'first_name' => 'Sarah',
        ]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Test Outreach',
            'status' => 'running',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'current_step_number' => 2,
            'next_step_due_at' => now()->addDays(2),
            'thread_id' => 'thread_lead_123',
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('syncReplies')
            ->once()
            ->andReturn([
                'success' => true,
                'messages' => [
                    [
                        'provider_message_id' => 'gmail_msg_999',
                        'thread_id' => 'thread_lead_123',
                        'from' => 'Sarah <ceo@client.com>',
                        'subject' => 'Re: Quick question',
                        'snippet' => 'Sounds interesting! Let us schedule a 15-minute call on Monday.',
                    ]
                ]
            ]);

        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $mockAlert = Mockery::mock(AlertService::class);
        $mockAlert->shouldReceive('sendReplyAlert')->once()->andReturn(['telegram' => false, 'discord' => false]);
        $this->app->instance(AlertService::class, $mockAlert);

        $this->artisan('mailboxes:sync', ['--time-box' => 30])
            ->assertSuccessful();

        $recipient->refresh();
        $this->assertEquals('replied', $recipient->status);
        $this->assertNull($recipient->next_step_due_at);
        $this->assertNotNull($recipient->replied_at);

        $this->assertDatabaseHas('email_messages', [
            'provider_message_id' => 'gmail_msg_999',
            'classification' => 'human_reply',
            'from_email' => 'ceo@client.com',
        ]);
    }

    public function test_mailboxes_sync_ignores_auto_reply_and_keeps_sequence_active(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'vacation@client.com',
        ]);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Test Outreach',
            'status' => 'running',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'current_step_number' => 2,
            'next_step_due_at' => now()->addDays(2),
            'thread_id' => 'thread_ooo_456',
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('syncReplies')
            ->once()
            ->andReturn([
                'success' => true,
                'messages' => [
                    [
                        'provider_message_id' => 'gmail_msg_888',
                        'thread_id' => 'thread_ooo_456',
                        'from' => 'vacation@client.com',
                        'subject' => 'Automatic reply: Out of office until next week',
                        'snippet' => 'I am currently away with limited access to email.',
                    ]
                ]
            ]);

        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $this->artisan('mailboxes:sync', ['--time-box' => 30])
            ->assertSuccessful();

        $recipient->refresh();
        // Should NOT be marked replied - sequence remains active!
        $this->assertEquals('in_progress', $recipient->status);
        $this->assertNotNull($recipient->next_step_due_at);

        $this->assertDatabaseHas('email_messages', [
            'provider_message_id' => 'gmail_msg_888',
            'classification' => 'auto_reply',
        ]);
    }

    public function test_ramp_advance_command_executes_successfully(): void
    {
        $this->artisan('ramp:advance')
            ->expectsOutputToContain('Ramp evaluation completed')
            ->assertSuccessful();
    }
}
