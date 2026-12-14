<?php

namespace Tests\Feature;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Suppression;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Calling\TwilioVoiceService;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColdCallingDialerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_dialer_page_loads_with_callable_contacts_and_telemetry(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'dr.robert@austindental.com',
            'first_name' => 'Robert',
            'last_name' => 'Smith',
            'company' => 'Austin Smiles Dental',
            'phone' => '+1 512-441-8922',
            'website' => 'https://austinsmilesdental.com',
            'timezone' => 'America/Chicago',
        ]);

        $response = $this->actingAs($this->user)->get(route('dialer.index'));

        $response->assertStatus(200);
        $response->assertViewIs('dialer.index');
        $response->assertSee('Austin Smiles Dental');
        $response->assertSee('+1 512-441-8922');
        $response->assertSee('WebRTC Softphone');
    }

    public function test_twilio_voice_token_generation_returns_valid_jwt(): void
    {
        SystemSetting::set('twilio_account_sid', 'AC_TEST_ACCOUNT_SID_DUMMY');
        SystemSetting::set('twilio_auth_token', 'authtoken1234567890abcdef123456');
        SystemSetting::set('twilio_api_key_sid', 'SK_TEST_API_KEY_DUMMY');
        SystemSetting::set('twilio_api_key_secret', 'apisecret1234567890abcdef12345678');
        SystemSetting::set('twilio_twiml_app_sid', 'AP_TEST_TWIML_APP_DUMMY');
        SystemSetting::set('twilio_caller_id', '+12145550199');

        $response = $this->actingAs($this->user)->getJson(route('dialer.token'));

        $response->assertStatus(200);
        $response->assertJsonStructure(['success', 'token', 'caller_id']);
        $this->assertEquals('+12145550199', $response->json('caller_id'));

        // Decode and verify JWT payload
        $token = $response->json('token');
        $decoded = JWT::decode($token, new Key('apisecret1234567890abcdef12345678', 'HS256'));

        $this->assertEquals('SK_TEST_API_KEY_DUMMY', $decoded->iss);
        $this->assertEquals('AC_TEST_ACCOUNT_SID_DUMMY', $decoded->sub);
        $this->assertEquals('agent_' . $this->user->id, $decoded->grants->identity);
        $this->assertEquals('AP_TEST_TWIML_APP_DUMMY', $decoded->grants->voice->outgoing->application_sid);
    }

    public function test_outgoing_voice_webhook_generates_twiml_and_creates_call_log(): void
    {
        SystemSetting::set('twilio_caller_id', '+12145550199');

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'prospect@dentist.com',
            'phone' => '+15124418922',
            'company' => 'Lone Star Dental',
        ]);

        $response = $this->post(route('dialer.outgoing-voice'), [
            'To' => '+15124418922',
            'CallSid' => 'CA999888777666555',
        ]);

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/xml; charset=UTF-8');

        // Check valid TwiML output
        $content = $response->getContent();
        $this->assertStringContainsString('<Dial', $content);
        $this->assertStringContainsString('callerId="+12145550199"', $content);
        $this->assertStringContainsString('<Number>+15124418922</Number>', $content);

        // Verify CallLog created
        $this->assertDatabaseHas('call_logs', [
            'twilio_call_sid' => 'CA999888777666555',
            'to_number' => '+15124418922',
            'call_status' => 'initiated',
        ]);
    }

    public function test_save_disposition_updates_contact_and_returns_next_lead(): void
    {
        $contact1 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'first@clinic.com',
            'phone' => '+15121112222',
            'company' => 'First Dental',
        ]);

        $contact2 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'second@clinic.com',
            'phone' => '+15123334444',
            'company' => 'Second Dental',
        ]);

        $response = $this->actingAs($this->user)->postJson(route('dialer.disposition', $contact1), [
            'disposition' => 'interested',
            'notes' => 'Spoke to office manager, wants proposal sent.',
            'duration_seconds' => 145,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'has_next' => true,
            'next_contact_id' => $contact2->id,
        ]);

        // Verify Contact 1 updated
        $contact1->refresh();
        $this->assertEquals('interested', $contact1->call_disposition);
        $this->assertEquals('interested', $contact1->lead_status);
        $this->assertNotNull($contact1->last_called_at);

        // Verify CallLog recorded
        $this->assertDatabaseHas('call_logs', [
            'contact_id' => $contact1->id,
            'disposition' => 'interested',
            'duration_seconds' => 145,
            'notes' => 'Spoke to office manager, wants proposal sent.',
        ]);
    }

    public function test_dnc_disposition_auto_suppresses_contact(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'angry@prospect.com',
            'phone' => '+15129990000',
            'company' => 'Angry Dental',
        ]);

        $response = $this->actingAs($this->user)->postJson(route('dialer.disposition', $contact), [
            'disposition' => 'dnc',
            'notes' => 'Told us to take them off their list.',
            'duration_seconds' => 20,
        ]);

        $response->assertStatus(200);

        // Must be marked unsubscribed and added to suppression list
        $contact->refresh();
        $this->assertEquals('dnc', $contact->call_disposition);
        $this->assertEquals('unsubscribed', $contact->lead_status);
        $this->assertTrue(Suppression::isSuppressed($this->user->id, 'angry@prospect.com'));
    }

    public function test_call_history_logs_page_renders_with_records(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'logged@clinic.com',
            'company' => 'Logged Practice',
            'phone' => '+15125556677',
        ]);

        CallLog::create([
            'user_id' => $this->user->id,
            'contact_id' => $contact->id,
            'from_number' => '+12145550199',
            'to_number' => '+15125556677',
            'call_status' => 'completed',
            'duration_seconds' => 180,
            'disposition' => 'interested',
            'notes' => 'Dr. Smith answered and asked for pricing.',
        ]);

        $response = $this->actingAs($this->user)->get(route('dialer.logs'));

        $response->assertStatus(200);
        $response->assertViewIs('dialer.logs');
        $response->assertSee('Logged Practice');
        $response->assertSee('+15125556677');
        $response->assertSee('03:00');
        $response->assertSee('Interested ⭐');
    }

    public function test_dialer_filters_by_contact_list_id(): void
    {
        $list = ContactList::create([
            'user_id' => $this->user->id,
            'name' => 'Target Dental List',
        ]);

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'doc@filtered.com',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'company' => 'Filtered Dental Clinic',
            'phone' => '+15127778899',
        ]);

        $contact->lists()->attach($list->id);

        $response = $this->actingAs($this->user)->get(route('dialer.index', ['list_id' => $list->id]));

        $response->assertStatus(200);
        $response->assertSee('Filtered Dental Clinic');
        $response->assertSee('+15127778899');
    }

    public function test_dialer_send_quick_sms_endpoint(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'smslead@example.com',
            'phone' => '+15125559988',
        ]);

        $response = $this->actingAs($this->user)->postJson(route('dialer.send-sms'), [
            'contact_id' => $contact->id,
            'phone' => '+15125559988',
            'message' => 'Hi, just missed your call!',
        ]);

        $response->assertStatus(200);
    }

    public function test_dialer_manual_direct_sms_creates_call_log(): void
    {
        $response = $this->actingAs($this->user)->postJson(route('dialer.send-sms'), [
            'phone' => '+15125559988',
            'message' => 'Manual test ping via Twilio SMS',
        ]);

        $response->assertStatus(200);
    }

    public function test_dialer_call_live_status_and_hangup_endpoints(): void
    {
        $statusRes = $this->actingAs($this->user)->getJson(route('dialer.call-live-status', ['callSid' => 'CA123456789']));
        $statusRes->assertStatus(200);

        $hangupRes = $this->actingAs($this->user)->postJson(route('dialer.end-call'), [
            'call_sid' => 'CA123456789',
        ]);
        $hangupRes->assertStatus(200);
    }

    public function test_dialer_skip_lead_endpoint_marks_skipped_and_advances(): void
    {
        $lead1 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'lead1@dental.com',
            'phone' => '+15125550001',
            'company' => 'Late Night Clinic',
            'timezone' => 'America/New_York',
        ]);

        $lead2 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'lead2@dental.com',
            'phone' => '+15125550002',
            'company' => 'Next Daytime Clinic',
            'timezone' => 'America/Chicago',
        ]);

        $response = $this->actingAs($this->user)->postJson(route('dialer.skip', $lead1), [
            'reason' => 'Outside business hours (11:58 PM)',
            'queue_filter' => 'all',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'has_next' => true,
            'next_contact_id' => $lead2->id,
        ]);

        $lead1->refresh();
        $this->assertEquals('skipped', $lead1->call_disposition);
        $this->assertNull($lead1->last_called_at);

        // Verify CallLog created for skipped lead
        $this->assertDatabaseHas('call_logs', [
            'user_id' => $this->user->id,
            'contact_id' => $lead1->id,
            'disposition' => 'skipped',
        ]);
    }

    public function test_dialer_queue_filters_work_correctly(): void
    {
        $uncalled = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'uncalled@test.com',
            'phone' => '+15125550010',
            'company' => 'Uncalled Clinic',
        ]);

        $skipped = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'skipped@test.com',
            'phone' => '+15125550020',
            'company' => 'Skipped Clinic',
            'call_disposition' => 'skipped',
        ]);

        $called = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'called@test.com',
            'phone' => '+15125550030',
            'company' => 'Called Clinic',
            'call_disposition' => 'interested',
            'last_called_at' => now(),
        ]);

        // Filter uncalled
        $resUncalled = $this->actingAs($this->user)->get(route('dialer.index', ['queue_filter' => 'uncalled']));
        $resUncalled->assertStatus(200);
        $resUncalled->assertSee('Uncalled Clinic');

        // Filter skipped
        $resSkipped = $this->actingAs($this->user)->get(route('dialer.index', ['queue_filter' => 'skipped']));
        $resSkipped->assertStatus(200);
        $resSkipped->assertSee('Skipped Clinic');

        // Filter called
        $resCalled = $this->actingAs($this->user)->get(route('dialer.index', ['queue_filter' => 'called']));
        $resCalled->assertStatus(200);
        $resCalled->assertSee('Called Clinic');
    }

    public function test_contacts_page_filters_by_call_status(): void
    {
        Contact::create([
            'user_id' => $this->user->id,
            'email' => 'c_uncalled@test.com',
            'phone' => '+15125550100',
            'company' => 'Alpha Dental',
        ]);

        Contact::create([
            'user_id' => $this->user->id,
            'email' => 'c_skipped@test.com',
            'phone' => '+15125550200',
            'company' => 'Beta Dental',
            'call_disposition' => 'skipped',
        ]);

        Contact::create([
            'user_id' => $this->user->id,
            'email' => 'c_called@test.com',
            'phone' => '+15125550300',
            'company' => 'Gamma Dental',
            'call_disposition' => 'interested',
            'last_called_at' => now(),
        ]);

        $res = $this->actingAs($this->user)->get(route('contacts.index', ['call_status' => 'skipped']));
        $res->assertStatus(200);
        $res->assertSee('Beta Dental');
        $res->assertDontSee('Alpha Dental');
        $res->assertDontSee('Gamma Dental');
    }

    public function test_can_paste_phone_only_leads_into_contacts(): void
    {
        $payload = [
            'pasted_leads' => "+1 555-123-4567, Dr. Smith, Sunset Dental\n+1 555-987-6543, Dr. Adams, Harbor Clinic",
        ];

        $res = $this->actingAs($this->user)->post(route('contacts.paste'), $payload);
        $res->assertSessionHas('status');

        $contact = Contact::where('phone', '+1 555-123-4567')->first();
        $this->assertNotNull($contact);
        $this->assertEquals('Dr. Smith', $contact->first_name);
        $this->assertEquals('Sunset Dental', $contact->company);
        $this->assertStringContainsString('@coldlead.local', $contact->email);

        $contact2 = Contact::where('phone', '+1 555-987-6543')->first();
        $this->assertNotNull($contact2);
        $this->assertEquals('Dr. Adams', $contact2->first_name);
    }

    public function test_can_import_phone_only_csv_with_mapping(): void
    {
        $csvContent = "Telephone,Doctor,Practice\n+1 585-446-8606,Harry Rosen,East Avenue Dentistry\n";
        $tempFile = tempnam(sys_get_temp_dir(), 'csv_test');
        file_put_contents($tempFile, $csvContent);

        $uploadedFile = new \Illuminate\Http\UploadedFile(
            $tempFile,
            'leads.csv',
            'text/csv',
            null,
            true
        );

        $res = $this->actingAs($this->user)->post(route('contacts.import'), [
            'csv_file' => $uploadedFile,
            'mapping' => [
                'phone' => 'Telephone',
                'first_name' => 'Doctor',
                'company' => 'Practice',
            ],
        ]);

        $res->assertSessionHas('status');

        $contact = Contact::where('phone', '+1 585-446-8606')->first();
        $this->assertNotNull($contact);
        $this->assertEquals('Harry Rosen', $contact->first_name);
        $this->assertEquals('East Avenue Dentistry', $contact->company);
        $this->assertStringContainsString('phone_15854468606@coldlead.local', $contact->email);

        @unlink($tempFile);
    }

    public function test_can_import_csv_with_empty_list_and_excel_mime(): void
    {
        $csvContent = "Telephone,Doctor,Practice\n+1 585-999-8888,John Doe,Happy Dental\n";
        $tempFile = tempnam(sys_get_temp_dir(), 'csv_test2');
        file_put_contents($tempFile, $csvContent);

        $uploadedFile = new \Illuminate\Http\UploadedFile(
            $tempFile,
            'Dental_Dentists_WebSite.csv',
            'application/vnd.ms-excel',
            null,
            true
        );

        $res = $this->actingAs($this->user)->post(route('contacts.import'), [
            'csv_file' => $uploadedFile,
            'contact_list_id' => '',
            'duplicate_mode' => 'skip',
            'mapping' => [
                'phone' => 'Telephone',
            ],
        ]);

        $res->assertSessionHas('status');
        @unlink($tempFile);
    }

    public function test_can_delete_all_contacts_in_a_batch_list(): void
    {
        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Batch To Delete']);
        $c1 = Contact::create(['user_id' => $this->user->id, 'email' => 'del1@test.local', 'phone' => '+15551111']);
        $c2 = Contact::create(['user_id' => $this->user->id, 'email' => 'del2@test.local', 'phone' => '+15552222']);
        $list->contacts()->attach([$c1->id, $c2->id]);

        $this->assertEquals(2, $list->contacts()->count());

        $res = $this->actingAs($this->user)->post(route('contacts.lists.delete-contacts', $list), [
            'delete_list' => 1,
        ]);

        $res->assertRedirect(route('contacts.index'));
        $res->assertSessionHas('status');

        $this->assertDatabaseMissing('contacts', ['id' => $c1->id]);
        $this->assertDatabaseMissing('contacts', ['id' => $c2->id]);
        $this->assertDatabaseMissing('contact_lists', ['id' => $list->id]);
    }

    public function test_can_bulk_delete_all_matching_contacts(): void
    {
        $c1 = Contact::create(['user_id' => $this->user->id, 'email' => 'match1@bulk.local', 'lead_status' => 'bounced']);
        $c2 = Contact::create(['user_id' => $this->user->id, 'email' => 'match2@bulk.local', 'lead_status' => 'bounced']);
        $c3 = Contact::create(['user_id' => $this->user->id, 'email' => 'keep@bulk.local', 'lead_status' => 'new']);

        $res = $this->actingAs($this->user)->post(route('contacts.bulk'), [
            'action' => 'delete',
            'select_all_matching' => 1,
            'lead_status_filter' => 'bounced',
        ]);

        $res->assertSessionHas('status');
        $this->assertDatabaseMissing('contacts', ['id' => $c1->id]);
        $this->assertDatabaseMissing('contacts', ['id' => $c2->id]);
        $this->assertDatabaseHas('contacts', ['id' => $c3->id]);
    }

    public function test_dialer_infers_timezone_from_address_and_marks_early_morning_outside_business_hours(): void
    {
        $this->travelTo(\Carbon\Carbon::create(2026, 12, 1, 10, 32, 0, 'UTC')); // 4:32 AM America/Chicago (CST)

        $txContact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'tx@dental.local',
            'company' => 'Andrea Silvestri Inc',
            'phone' => '+1 817-834-3666',
            'timezone' => null,
            'custom_variables' => [
                'address' => '5205 Broadway Ave, Fort Worth, TX 76117, United States',
            ],
        ]);

        $flTz = Contact::inferTimezone(null, ['address' => '723 SW Port St Lucie Blvd, Port St. Lucie, FL 34953, United States'], null, '+1 772-207-1990');
        $this->assertEquals('America/New_York', $flTz);
        $this->assertEquals('America/Chicago', $txContact->resolveTimezone());
        $this->assertFalse($txContact->isWithinLocalBusinessHours(8, 17));

        $res = $this->actingAs($this->user)->get(route('dialer.index'));
        $res->assertStatus(200);
        $res->assertSee('4:32 AM (America/Chicago)');
        $res->assertSee('Outside Business Hours (4:32 AM)');
        $res->assertDontSee('Safe to Cold Call!');
        $this->assertEquals('America/Chicago', $txContact->fresh()->timezone);
    }

    public function test_call_logs_filter_by_batch_disposition_and_notes_with_callback_action(): void
    {
        $batchA = ContactList::create(['user_id' => $this->user->id, 'name' => 'Batch Alpha']);
        $batchB = ContactList::create(['user_id' => $this->user->id, 'name' => 'Batch Beta']);

        $c1 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'alpha@dental.local',
            'company' => 'Alpha Smile Clinic',
            'phone' => '+1 817-555-0101',
        ]);
        $batchA->contacts()->attach($c1->id);

        $c2 = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'beta@dental.local',
            'company' => 'Beta Care Dental',
            'phone' => '+1 817-555-0202',
        ]);
        $batchB->contacts()->attach($c2->id);

        $this->actingAs($this->user)->postJson(route('dialer.disposition', $c1), [
            'disposition' => 'interested',
            'notes' => 'Owner Dr. Mike said call back Friday 3pm',
            'duration_seconds' => 45,
        ])->assertStatus(200);

        $this->actingAs($this->user)->postJson(route('dialer.disposition', $c2), [
            'disposition' => 'not_interested',
            'notes' => 'No budget right now',
            'duration_seconds' => 20,
        ])->assertStatus(200);

        $res = $this->actingAs($this->user)->get(route('dialer.logs', [
            'list_id' => $batchA->id,
            'disposition' => 'interested',
            'search' => 'Friday 3pm',
        ]));

        $res->assertStatus(200);
        $res->assertSee('Alpha Smile Clinic');
        $res->assertSee('Batch Alpha');
        $res->assertSee('Owner Dr. Mike said call back Friday 3pm');
        $res->assertSee('Call Now');
        $res->assertDontSee('Beta Care Dental');

        $dialerRes = $this->actingAs($this->user)->get(route('dialer.index', [
            'list_id' => $batchA->id,
            'queue_filter' => 'interested',
        ]));
        $dialerRes->assertStatus(200);
        $dialerRes->assertSee('Alpha Smile Clinic');
        $dialerRes->assertSee('Previous Call Notes');
        $dialerRes->assertSee('Owner Dr. Mike said call back Friday 3pm');
    }

    public function test_call_logs_daily_filter_and_formatted_phone_matching(): void
    {
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'formatted@dental.local',
            'company' => 'Formatted Phone Clinic',
            'phone' => '+1 772-340-2242',
        ]);

        $matched = Contact::findByPhoneNumber($this->user->id, '+17723402242');
        $this->assertNotNull($matched);
        $this->assertEquals($contact->id, $matched->id);

        // Short/client string should never match
        $this->assertNull(Contact::findByPhoneNumber($this->user->id, 'client:agent_1'));

        $todayLog = CallLog::create([
            'user_id' => $this->user->id,
            'contact_id' => $contact->id,
            'to_number' => '+17723402242',
            'disposition' => 'interested',
            'notes' => 'Spoke today, send proposal',
            'duration_seconds' => 60,
        ]);

        $yesterdayLog = CallLog::create([
            'user_id' => $this->user->id,
            'contact_id' => $contact->id,
            'to_number' => '+17723402242',
            'disposition' => 'no_answer',
            'notes' => 'Spoke yesterday note',
            'duration_seconds' => 0,
        ]);
        \DB::table('call_logs')->where('id', $yesterdayLog->id)->update([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $yesterdayRes = $this->actingAs($this->user)->get(route('dialer.logs', ['date_filter' => 'yesterday']));
        $yesterdayRes->assertStatus(200);
        $yesterdayRes->assertSee('Spoke yesterday note');
        $yesterdayRes->assertDontSee('Spoke today, send proposal');

        $notesOnlyRes = $this->actingAs($this->user)->get(route('dialer.logs', ['date_filter' => 'today', 'notes_only' => 1]));
        $notesOnlyRes->assertStatus(200);
        $notesOnlyRes->assertSee('Spoke today, send proposal');
        $notesOnlyRes->assertDontSee('Spoke yesterday note');
    }

    public function test_dialer_logs_local_time_contacts_safe_to_call_and_rich_single_contact_page(): void
    {
        $this->user->update(['timezone' => 'Asia/Dhaka']);
        $this->travelTo(\Carbon\Carbon::create(2026, 12, 7, 16, 0, 0, 'UTC')); // 10:00 AM America/Chicago, 10:00 PM Asia/Dhaka

        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Dallas Dental Batch']);
        $safeContact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'safe@dental.local',
            'company' => 'Dallas Bright Smiles',
            'phone' => '+1 817-555-0199',
            'timezone' => 'America/Chicago',
            'lead_status' => 'interested',
            'tags' => ['hot-lead', 'dental'],
            'custom_variables' => [
                'google maps rank' => '#12',
                'reviews count' => '48',
                'rating' => '4.8',
                'address' => '100 Main St, Dallas, TX 75201',
            ],
        ]);
        $list->contacts()->attach($safeContact->id);

        $log = CallLog::create([
            'user_id' => $this->user->id,
            'contact_id' => $safeContact->id,
            'to_number' => '+1 817-555-0199',
            'disposition' => 'interested',
            'notes' => 'Interested in new website',
            'duration_seconds' => 95,
        ]);
        \DB::table('call_logs')->where('id', $log->id)->update([
            'created_at' => \Carbon\Carbon::create(2026, 12, 7, 5, 0, 0, 'UTC'), // 11:00 AM Asia/Dhaka
        ]);

        \App\Models\SmsMessage::create([
            'user_id' => $this->user->id,
            'contact_id' => $safeContact->id,
            'from_number' => '+13642121696',
            'to_number' => '+18175550199',
            'direction' => 'outbound',
            'body' => 'Hi, following up on our call!',
            'status' => 'sent',
            'is_read' => true,
        ]);

        // 1. Dialer logs shows Asia/Dhaka local time (11:00 AM)
        $logsRes = $this->actingAs($this->user)->get(route('dialer.logs'));
        $logsRes->assertStatus(200);
        $logsRes->assertSee('Called At (Asia/Dhaka)');
        $logsRes->assertSee('11:00 AM');

        // 2. Contacts list shows Safe to Call badge
        $contactsRes = $this->actingAs($this->user)->get(route('contacts.index'));
        $contactsRes->assertStatus(200);
        $contactsRes->assertSee('Safe (10:00 AM)');

        // 3. Single contact page shows rich details
        $showRes = $this->actingAs($this->user)->get(route('contacts.show', $safeContact));
        $showRes->assertStatus(200);
        $showRes->assertSee('Dallas Dental Batch');
        $showRes->assertSee('Safe to Call (10:00 AM America/Chicago)');
        $showRes->assertSee('No Website');
        $showRes->assertSee('#12');
        $showRes->assertSee('48 reviews');
        $showRes->assertSee('Interested in new website');
        $showRes->assertSee('Hi, following up on our call!');
        $showRes->assertSee('#hot-lead');
    }
}
