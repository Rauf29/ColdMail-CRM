<?php

namespace Tests\Feature;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\SmsMessage;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Calling\TwilioVoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MultiUserTeamTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $agentA;
    protected User $agentB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Master Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'twilio_phone_number' => '+15550001111',
            'is_active' => true,
        ]);

        $this->agentA = User::factory()->create([
            'name' => 'Agent Alpha',
            'email' => 'alpha@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'agent',
            'twilio_phone_number' => '+15550002222',
            'is_active' => true,
        ]);

        $this->agentB = User::factory()->create([
            'name' => 'Agent Beta',
            'email' => 'beta@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'agent',
            'twilio_phone_number' => '+15550003333',
            'is_active' => true,
        ]);

        SystemSetting::set('twilio_account_sid', 'AC_TEST_ACCOUNT_SID_DUMMY', 'string');
        SystemSetting::set('twilio_auth_token', 'test_auth_token_12345', 'string');
        SystemSetting::set('twilio_api_key_sid', 'SK_TEST_API_KEY_DUMMY', 'string');
        SystemSetting::set('twilio_api_key_secret', 'apisecret1234567890abcdef12345678', 'string');
        SystemSetting::set('twilio_twiml_app_sid', 'AP_TEST_TWIML_APP_DUMMY', 'string');
        SystemSetting::set('twilio_caller_id', '+15550001111', 'string');
    }

    public function test_admin_can_create_edit_and_disable_agents_and_disabled_agent_cannot_login(): void
    {
        $this->actingAs($this->admin)->get(route('users.index'))->assertOk();

        $res = $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Agent Gamma',
            'email' => 'gamma@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'timezone' => 'Asia/Dhaka',
            'twilio_phone_number' => '+15550004444',
        ]);

        $res->assertRedirect(route('users.index'));
        $gamma = User::where('email', 'gamma@example.com')->first();
        $this->assertNotNull($gamma);
        $this->assertSame('agent', $gamma->role);
        $this->assertSame('+15550004444', $gamma->twilio_phone_number);
        $this->assertTrue($gamma->is_active);

        // Disable Gamma
        $this->actingAs($this->admin)
            ->post(route('users.toggle-active', $gamma))
            ->assertRedirect(route('users.index'));

        $gamma->refresh();
        $this->assertFalse($gamma->is_active);

        // Disabled user login attempt is rejected
        $loginRes = $this->post('/login', [
            'email' => 'gamma@example.com',
            'password' => 'password123',
        ]);
        $loginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        // Already-authenticated disabled user is forcibly logged out on next request
        $this->actingAs($gamma)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($gamma)->getJson(route('dialer.token'))->assertStatus(403);
    }

    public function test_agent_cannot_access_admin_only_routes_but_can_access_calling_and_sms_routes(): void
    {
        $adminOnlyRoutes = [
            '/campaigns',
            '/mailboxes',
            '/replies',
            '/templates',
            '/analytics',
            '/suppressions',
            '/settings',
            '/users',
        ];

        foreach ($adminOnlyRoutes as $uri) {
            $this->actingAs($this->agentA)
                ->get($uri)
                ->assertStatus(403);
        }

        $agentAllowedRoutes = [
            '/dashboard',
            '/contacts',
            '/dialer',
            '/dialer/logs',
            '/sms',
        ];

        foreach ($agentAllowedRoutes as $uri) {
            $this->actingAs($this->agentA)
                ->get($uri)
                ->assertStatus(200);
        }
    }

    public function test_lead_visibility_isolation_and_admin_assignment_and_agent_uploads(): void
    {
        $leadForAlpha = Contact::create([
            'user_id' => $this->admin->id,
            'assigned_to' => $this->agentA->id,
            'email' => 'lead.alpha@clinic.com',
            'first_name' => 'Alpha',
            'phone' => '+13105551001',
        ]);

        $leadUploadedByBeta = Contact::create([
            'user_id' => $this->agentB->id,
            'assigned_to' => $this->agentB->id,
            'email' => 'lead.beta@clinic.com',
            'first_name' => 'Beta',
            'phone' => '+13105551002',
        ]);

        // Alpha sees Alpha's lead, NOT Beta's lead
        $this->assertTrue($leadForAlpha->isAccessibleBy($this->agentA));
        $this->assertFalse($leadUploadedByBeta->isAccessibleBy($this->agentA));
        $this->actingAs($this->agentA)->get(route('contacts.show', $leadUploadedByBeta))->assertStatus(403);

        // Agent Alpha CANNOT permanently delete Admin-owned assigned lead
        $this->actingAs($this->agentA)->delete(route('contacts.destroy', $leadForAlpha))->assertStatus(403);
        $this->assertDatabaseHas('contacts', ['id' => $leadForAlpha->id]);

        // Admin sees BOTH (including Beta's uploaded lead)
        $this->assertTrue($leadForAlpha->isAccessibleBy($this->admin));
        $this->assertTrue($leadUploadedByBeta->isAccessibleBy($this->admin));
        $this->actingAs($this->admin)->get(route('contacts.show', $leadUploadedByBeta))->assertStatus(200);

        // Admin can bulk assign a lead to Alpha
        $unassignedLead = Contact::create([
            'user_id' => $this->admin->id,
            'assigned_to' => null,
            'email' => 'unassigned@clinic.com',
            'first_name' => 'Unassigned',
            'phone' => '+13105551003',
        ]);

        $this->actingAs($this->admin)->post(route('contacts.bulk'), [
            'action' => 'assign_to_user',
            'assigned_to' => $this->agentA->id,
            'contact_ids' => [$unassignedLead->id],
        ])->assertRedirect();

        $this->assertSame($this->agentA->id, $unassignedLead->fresh()->assigned_to);
        $this->assertTrue($unassignedLead->fresh()->isAccessibleBy($this->agentA));
    }

    public function test_multi_number_twilio_outgoing_incoming_voice_and_sms_routing(): void
    {
        // Token for Agent A returns Agent A's dedicated Twilio number
        $tokenRes = $this->actingAs($this->agentA)->getJson(route('dialer.token'));
        $tokenRes->assertOk()->assertJson([
            'success' => true,
            'caller_id' => '+15550002222',
        ]);

        // Outgoing voice webhook from client:agent_{agentB} uses Agent B's callerId
        $outRes = $this->post(route('dialer.outgoing-voice'), [
            'From' => 'client:agent_' . $this->agentB->id,
            'To' => '+13105559999',
            'CallSid' => 'CA_MULTI_USER_OUT_1',
        ]);
        $outRes->assertOk();
        $this->assertStringContainsString('callerId="+15550003333"', $outRes->getContent());
        $this->assertDatabaseHas('call_logs', [
            'twilio_call_sid' => 'CA_MULTI_USER_OUT_1',
            'user_id' => $this->agentB->id,
            'performed_by_user_id' => $this->agentB->id,
            'from_number' => '+15550003333',
        ]);

        // Incoming voice webhook to Agent A's Twilio number rings <Client>agent_{agentA}</Client>
        $inRes = $this->post(route('dialer.incoming-voice'), [
            'From' => '+13105558888',
            'To' => '+15550002222',
            'CallSid' => 'CA_MULTI_USER_IN_1',
        ]);
        $inRes->assertOk();
        $this->assertStringContainsString('<Client>agent_' . $this->agentA->id . '</Client>', $inRes->getContent());

        // Incoming SMS webhook to Agent B's Twilio number stores under Agent B's inbox
        $smsRes = $this->post(route('webhooks.twilio.sms'), [
            'From' => '+13105557777',
            'To' => '+15550003333',
            'Body' => 'Yes, please call me back at 3pm',
            'MessageSid' => 'SM_MULTI_USER_IN_1',
        ]);
        $smsRes->assertOk();
        $this->assertDatabaseHas('sms_messages', [
            'twilio_message_sid' => 'SM_MULTI_USER_IN_1',
            'user_id' => $this->agentB->id,
            'to_number' => '+15550003333',
            'direction' => 'inbound',
        ]);
    }

    public function test_admin_calling_agent_assigned_lead_counts_on_admin_dashboard_and_records_performed_by(): void
    {
        $lead = Contact::create([
            'user_id' => $this->admin->id,
            'assigned_to' => $this->agentA->id,
            'email' => 'shared.lead@clinic.com',
            'first_name' => 'Shared',
            'phone' => '+13105554321',
        ]);

        $res = $this->actingAs($this->admin)->postJson(route('dialer.disposition', $lead), [
            'disposition' => 'interested',
            'notes' => 'Admin spoke with owner, warm lead!',
            'duration_seconds' => 95,
        ]);

        $res->assertOk()->assertJson(['success' => true]);

        $log = CallLog::where('contact_id', $lead->id)->first();
        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame($this->admin->id, $log->performed_by_user_id);

        // Agent A can view the shared lead's previous call note & see Called by: Master Admin
        $dialerView = $this->actingAs($this->agentA)->get(route('dialer.index', ['contact_id' => $lead->id]));
        $dialerView->assertOk();
        $dialerView->assertSee('Called by: Master Admin');
        $dialerView->assertSee('Admin spoke with owner, warm lead!');
    }

    public function test_unassigned_agent_sees_notice_and_cannot_call_until_admin_assigns_number(): void
    {
        $unassignedAgent = User::factory()->create([
            'name' => 'Unassigned Agent',
            'email' => 'unassigned@example.com',
            'role' => 'agent',
            'twilio_phone_number' => null,
            'is_active' => true,
        ]);

        // Dashboard, Dialer, and SMS Inbox show notice
        $this->actingAs($unassignedAgent)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Twilio Number Not Assigned');

        $this->actingAs($unassignedAgent)->get(route('dialer.index'))
            ->assertOk()
            ->assertSee('Your Twilio number is not assigned yet');

        $this->actingAs($unassignedAgent)->get(route('sms.index'))
            ->assertOk()
            ->assertSee('Your Twilio number is not assigned yet');

        // Calling token, Quick SMS, and SMS reply are blocked with clear error
        $this->actingAs($unassignedAgent)->getJson(route('dialer.token'))
            ->assertStatus(422)
            ->assertJsonFragment(['success' => false]);

        $this->actingAs($unassignedAgent)->postJson(route('dialer.send-sms'), [
            'phone' => '+13105551234',
            'message' => 'Test',
        ])->assertStatus(422);

        $this->actingAs($unassignedAgent)->postJson(route('sms.reply'), [
            'phone' => '+13105551234',
            'message' => 'Test',
        ])->assertStatus(422);

        // Once Admin assigns a number, Agent gets token with their assigned number
        $unassignedAgent->update(['twilio_phone_number' => '+15550009999']);
        $this->actingAs($unassignedAgent)->getJson(route('dialer.token'))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'caller_id' => '+15550009999',
            ]);
    }
}
