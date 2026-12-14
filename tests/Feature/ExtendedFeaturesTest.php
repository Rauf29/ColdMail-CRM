<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtendedFeaturesTest extends TestCase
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
            'email_address' => 'sender@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);
    }

    public function test_can_create_campaign_with_dynamic_multi_steps(): void
    {
        $response = $this->actingAs($this->user)->post(route('campaigns.store'), [
            'name' => 'High Ticket SaaS Pitch',
            'timezone' => 'America/New_York',
            'sending_window_start' => '08:30',
            'sending_window_end' => '17:30',
            'sending_days' => [1, 2, 3, 4, 5],
            'mailboxes' => [$this->mailbox->id],
            'steps' => [
                ['subject' => 'Idea for {{ company }}', 'body' => 'Hi {{ first_name }}, our pitch...', 'delay_days' => 0],
                ['subject' => '', 'body' => 'Following up on my last note...', 'delay_days' => 3],
                ['subject' => 'One final thought', 'body' => 'Last attempt to connect...', 'delay_days' => 5],
            ],
        ]);

        $response->assertRedirect();

        $campaign = Campaign::where('name', 'High Ticket SaaS Pitch')->first();
        $this->assertNotNull($campaign);
        $this->assertEquals(3, $campaign->steps()->count());

        $step1 = $campaign->steps()->where('step_number', 1)->first();
        $this->assertEquals('Idea for {{ company }}', $step1->subject_template);
        $this->assertEquals(0, $step1->delay_days);

        $step2 = $campaign->steps()->where('step_number', 2)->first();
        $this->assertEquals('Re: Idea for {{ company }}', $step2->subject_template);
        $this->assertEquals(3, $step2->delay_days);

        $step3 = $campaign->steps()->where('step_number', 3)->first();
        $this->assertEquals('One final thought', $step3->subject_template);
        $this->assertEquals(5, $step3->delay_days);
    }

    public function test_can_update_and_delete_campaign(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Old Campaign',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);
        $campaign->mailboxes()->attach($this->mailbox);
        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Old Subject',
            'body_template' => 'Old Body',
            'delay_days' => 0,
        ]);

        // Test update
        $updateResponse = $this->actingAs($this->user)->put(route('campaigns.update', $campaign), [
            'name' => 'Updated Campaign Name',
            'timezone' => 'Europe/London',
            'sending_window_start' => '10:00',
            'sending_window_end' => '16:00',
            'sending_days' => [1, 2, 3],
            'mailboxes' => [$this->mailbox->id],
            'steps' => [
                ['subject' => 'New Subject', 'body' => 'New Body', 'delay_days' => 0],
                ['subject' => 'Re: New Subject', 'body' => 'Follow-up Body', 'delay_days' => 2],
            ],
        ]);

        $updateResponse->assertRedirect(route('campaigns.show', $campaign));
        $campaign->refresh();
        $this->assertEquals('Updated Campaign Name', $campaign->name);
        $this->assertEquals(2, $campaign->steps()->count());

        // Test delete
        $deleteResponse = $this->actingAs($this->user)->delete(route('campaigns.destroy', $campaign));
        $deleteResponse->assertRedirect(route('campaigns.index'));
        $this->assertDatabaseMissing('campaigns', ['id' => $campaign->id]);
    }

    public function test_can_enroll_additional_leads_to_existing_campaign(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Target Outreach',
            'status' => 'draft',
            'timezone' => 'UTC',
        ]);

        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Doctors']);
        $c1 = Contact::create(['user_id' => $this->user->id, 'email' => 'doc1@clinic.test', 'first_name' => 'John']);
        $c2 = Contact::create(['user_id' => $this->user->id, 'email' => 'doc2@clinic.test', 'first_name' => 'Jane']);
        $list->contacts()->attach([$c1->id, $c2->id]);

        $response = $this->actingAs($this->user)->post(route('campaigns.enroll', $campaign), [
            'contact_list_id' => $list->id,
        ]);

        $response->assertSessionHas('status');
        $this->assertEquals(2, $campaign->recipients()->count());
        $this->assertDatabaseHas('campaign_recipients', [
            'campaign_id' => $campaign->id,
            'contact_id' => $c1->id,
            'status' => 'queued',
        ]);
    }

    public function test_mailbox_signature_can_be_saved(): void
    {
        $response = $this->actingAs($this->user)->post(route('mailboxes.signature', $this->mailbox), [
            'signature' => "Best regards,\nJane Doe\nPartner",
        ]);

        $response->assertSessionHas('status');
        $this->mailbox->refresh();
        $this->assertStringContainsString('Jane Doe', $this->mailbox->signature);
    }

    public function test_contacts_export_csv(): void
    {
        Contact::create([
            'user_id' => $this->user->id,
            'email' => 'lead@export.test',
            'first_name' => 'Export',
            'last_name' => 'User',
            'company' => 'Export Co',
        ]);

        $response = $this->actingAs($this->user)->get(route('contacts.export'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function test_clear_contact_list_and_update_contact(): void
    {
        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Temp List']);
        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'contact@test.test',
            'first_name' => 'OldName',
        ]);
        $list->contacts()->attach($contact->id);

        $this->assertEquals(1, $list->contacts()->count());

        // Update contact details
        $updateResp = $this->actingAs($this->user)->put(route('contacts.update', $contact), [
            'first_name' => 'NewName',
            'company' => 'Tech Corp',
        ]);
        $updateResp->assertSessionHas('status');
        $contact->refresh();
        $this->assertEquals('NewName', $contact->first_name);
        $this->assertEquals('Tech Corp', $contact->company);

        // Clear list
        $clearResp = $this->actingAs($this->user)->post(route('contacts.lists.clear', $list));
        $clearResp->assertSessionHas('status');
        $this->assertEquals(0, $list->contacts()->count());
        // Contact still exists in database
        $this->assertDatabaseHas('contacts', ['id' => $contact->id]);
    }

    public function test_campaign_is_within_sending_window(): void
    {
        // Window 00:00 to 23:59 on all days [1..7]
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Always Open',
            'status' => 'running',
            'timezone' => 'UTC',
            'sending_window_start' => '00:00:00',
            'sending_window_end' => '23:59:59',
            'sending_days' => [1, 2, 3, 4, 5, 6, 7],
        ]);

        $this->assertTrue($campaign->isWithinSendingWindow());

        // Window with no days allowed
        $campaignRestricted = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Restricted',
            'status' => 'running',
            'timezone' => 'UTC',
            'sending_window_start' => '09:00:00',
            'sending_window_end' => '17:00:00',
            'sending_days' => [99], // Impossible day
        ]);

        $this->assertFalse($campaignRestricted->isWithinSendingWindow());
    }
}
