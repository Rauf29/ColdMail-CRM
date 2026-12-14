<?php

namespace Tests\Feature;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\SmsMessage;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsInboxAndInboundTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();

        SystemSetting::set('twilio_account_sid', 'AC_TEST_ACCOUNT_SID_DUMMY');
        SystemSetting::set('twilio_auth_token', 'authtoken1234567890abcdef123456');
        SystemSetting::set('twilio_caller_id', '+13642121696');
    }

    public function test_sms_inbox_requires_authentication(): void
    {
        $response = $this->get(route('sms.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_sms_inbox_renders_empty_state_cleanly(): void
    {
        $response = $this->actingAs($this->user)->get(route('sms.index'));

        $response->assertStatus(200);
        $response->assertViewIs('sms.index');
        $response->assertSee('2-Way SMS Inbox');
        $response->assertSee('No SMS conversations yet');
    }

    public function test_incoming_sms_webhook_creates_inbound_record_and_call_log(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.smith@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'company' => 'Smith Dental Care',
            'phone' => '+15124418922',
        ]);

        $payload = [
            'From' => '+15124418922',
            'To' => '+13642121696',
            'Body' => 'Yes, please text me the audit report!',
            'MessageSid' => 'SM99998888777766665555444433332222',
        ];

        $response = $this->post(route('webhooks.twilio.sms'), $payload);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/xml; charset=UTF-8');

        $this->assertDatabaseHas('sms_messages', [
            'from_number' => '+15124418922',
            'to_number' => '+13642121696',
            'direction' => 'inbound',
            'body' => 'Yes, please text me the audit report!',
            'is_read' => false,
            'contact_id' => $contact->id,
        ]);

        $this->assertDatabaseHas('call_logs', [
            'contact_id' => $contact->id,
            'from_number' => '+15124418922',
            'to_number' => '+13642121696',
            'disposition' => 'interested',
        ]);
    }

    public function test_sms_inbox_renders_threads_and_marks_active_thread_as_read(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.smith@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'phone' => '+15124418922',
        ]);

        $inboundMsg = SmsMessage::create([
            'user_id' => $this->user->id,
            'contact_id' => $contact->id,
            'twilio_message_sid' => 'SM1111222233334444',
            'from_number' => '+15124418922',
            'to_number' => '+13642121696',
            'direction' => 'inbound',
            'body' => 'Can we schedule a call tomorrow at 3pm?',
            'status' => 'received',
            'is_read' => false,
        ]);

        $this->assertFalse($inboundMsg->fresh()->is_read);

        // Visiting the thread marks messages as read
        $response = $this->actingAs($this->user)->get(route('sms.index', ['phone' => '+15124418922']));

        $response->assertStatus(200);
        $response->assertSee('John Smith');
        $response->assertSee('Can we schedule a call tomorrow at 3pm?');

        $this->assertTrue($inboundMsg->fresh()->is_read);
    }

    public function test_send_sms_reply_dispatches_outbound_message(): void
    {
        Http::fake([
            'https://api.twilio.com/2010-04-01/Accounts/*/Messages.json' => Http::response([
                'sid' => 'SM7777888899990000',
                'status' => 'sent',
                'from' => '+13642121696',
                'to' => '+15124418922',
                'body' => 'Perfect, 3pm works great for us.',
            ], 200),
        ]);

        $response = $this->actingAs($this->user)->postJson(route('sms.reply'), [
            'phone' => '+15124418922',
            'message' => 'Perfect, 3pm works great for us.',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Message sent successfully!',
        ]);

        $this->assertDatabaseHas('sms_messages', [
            'from_number' => '+13642121696',
            'to_number' => '+15124418922',
            'direction' => 'outbound',
            'body' => 'Perfect, 3pm works great for us.',
            'status' => 'sent',
            'is_read' => true,
        ]);
    }

    public function test_inbound_voice_webhook_returns_twiml_and_logs_ringing_call(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.smith@example.com',
            'first_name' => 'John',
            'last_name' => 'Smith',
            'phone' => '+15124418922',
        ]);

        $payload = [
            'From' => '+15124418922',
            'To' => '+13642121696',
            'CallSid' => 'CA99998888777766665555444433332222',
        ];

        $response = $this->post(route('dialer.incoming-voice'), $payload);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/xml; charset=UTF-8');
        $this->assertStringContainsString('<Client>agent_' . $this->user->id . '</Client>', $response->getContent());

        $this->assertDatabaseHas('call_logs', [
            'contact_id' => $contact->id,
            'twilio_call_sid' => 'CA99998888777766665555444433332222',
            'from_number' => '+15124418922',
            'call_status' => 'ringing',
        ]);
    }
}
