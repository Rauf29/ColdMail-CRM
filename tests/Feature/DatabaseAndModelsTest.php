<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\EmailSend;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseAndModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_be_created_with_role_and_timezone(): void
    {
        $user = User::create([
            'name' => 'Agency Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
            'timezone' => 'Asia/Dhaka',
            'role' => 'admin',
        ]);

        $this->assertDatabaseHas('users', [
            'email' => 'admin@agency.com',
            'timezone' => 'Asia/Dhaka',
            'role' => 'admin',
        ]);
        $this->assertTrue($user->isAdmin());
    }

    public function test_mailbox_encrypts_tokens_and_calculates_effective_limit(): void
    {
        $user = User::create([
            'name' => 'Agency Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'email_address' => 'outreach1@gmail.com',
            'encrypted_access_token' => 'plain_access_token_12345',
            'encrypted_refresh_token' => 'plain_refresh_token_67890',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        // Verify tokens are decrypted properly on model access
        $this->assertEquals('plain_access_token_12345', $mailbox->encrypted_access_token);
        $this->assertEquals('plain_refresh_token_67890', $mailbox->encrypted_refresh_token);

        // Verify effective daily limit default logic (min of current and 30)
        $this->assertEquals(10, $mailbox->effective_daily_limit);

        // When ramp reaches 30
        $mailbox->update(['daily_limit_current' => 30]);
        $this->assertEquals(30, $mailbox->fresh()->effective_daily_limit);

        // When admin sets custom cap > 30 (e.g. 35)
        $mailbox->update(['custom_cap' => 35]);
        $this->assertEquals(35, $mailbox->fresh()->effective_daily_limit);
    }

    public function test_contact_and_contact_list_association(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $list = ContactList::create([
            'user_id' => $user->id,
            'name' => 'SaaS Founders Q4',
        ]);

        $contact = Contact::create([
            'user_id' => $user->id,
            'email' => 'founder@startup.io',
            'first_name' => 'Alex',
            'last_name' => 'Rivera',
            'company' => 'Startup IO',
        ]);

        $list->contacts()->attach($contact->id);

        $this->assertCount(1, $list->fresh()->contacts);
        $this->assertEquals('Alex Rivera', $contact->full_name);
    }

    public function test_campaign_recipient_mailbox_locking_and_email_send(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'email_address' => 'sender@gmail.com',
        ]);

        $contact = Contact::create([
            'user_id' => $user->id,
            'email' => 'lead@target.com',
        ]);

        $campaign = Campaign::create([
            'user_id' => $user->id,
            'name' => 'Outreach Campaign #1',
            'status' => 'running',
        ]);

        $step1 = CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Quick question',
            'body_template' => 'Hi {{first_name}}, check this out.',
        ]);

        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'mailbox_id' => $mailbox->id, // locked
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $this->assertTrue($recipient->isLockedToMailbox());
        $this->assertEquals($mailbox->id, $recipient->mailbox_id);

        $idempotencyKey = EmailSend::generateIdempotencyKey($recipient->id, $step1->id);
        $rfcMessageId = EmailSend::generateRfcMessageId();

        $send = EmailSend::create([
            'campaign_recipient_id' => $recipient->id,
            'campaign_step_id' => $step1->id,
            'mailbox_id' => $mailbox->id,
            'status' => 'sending',
            'rfc_message_id' => $rfcMessageId,
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->assertTrue($send->isSending());
        $this->assertStringContainsString('@gmail.com', $send->rfc_message_id);
    }

    public function test_suppression_detection_and_management(): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);

        $this->assertFalse(Suppression::isSuppressed($user->id, 'badlead@domain.com'));

        Suppression::suppress($user->id, 'BadLead@Domain.com', 'unsubscribed');

        $this->assertTrue(Suppression::isSuppressed($user->id, 'badlead@domain.com'));
        $this->assertTrue(Suppression::isSuppressed($user->id, 'BADLEAD@DOMAIN.COM '));
    }

    public function test_system_settings_and_kill_switch(): void
    {
        $this->assertFalse(SystemSetting::isKillSwitchActive());

        SystemSetting::set('kill_switch_active', true, 'boolean', 'Emergency kill switch');
        $this->assertTrue(SystemSetting::isKillSwitchActive());

        SystemSetting::set('telegram_chat_id', '987654321', 'string');
        $this->assertEquals('987654321', SystemSetting::get('telegram_chat_id'));
    }
}
