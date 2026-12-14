<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\ContactList;
use App\Models\EmailMessage;
use App\Models\Mailbox;
use App\Models\Suppression;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_users_cannot_access_protected_routes(): void
    {
        $routes = [
            ['GET', route('dashboard')],
            ['GET', route('mailboxes.index')],
            ['GET', route('contacts.index')],
            ['GET', route('campaigns.index')],
            ['GET', route('replies.index')],
            ['GET', route('suppressions.index')],
            ['GET', route('settings.index')],
        ];

        foreach ($routes as [$method, $url]) {
            $response = $this->call($method, $url);
            $response->assertRedirect(route('login'));
        }
    }

    public function test_login_endpoint_is_rate_limited_against_brute_force(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@agency.test',
            'password' => bcrypt('secret-pass'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $response = $this->post(route('login.post'), [
                'email' => 'admin@agency.test',
                'password' => 'wrong-password',
            ]);
            $response->assertStatus(302);
        }

        // 6th attempt within 1 minute should be throttled
        $throttled = $this->post(route('login.post'), [
            'email' => 'admin@agency.test',
            'password' => 'wrong-password',
        ]);
        $throttled->assertStatus(429);
    }

    public function test_users_cannot_modify_or_delete_other_users_resources_idor(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create(['role' => 'agent']);

        $mailboxA = Mailbox::create([
            'user_id' => $userA->id,
            'provider' => 'gmail',
            'email_address' => 'owner@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $listA = ContactList::create([
            'user_id' => $userA->id,
            'name' => 'Private List A',
        ]);

        $contactA = Contact::create([
            'user_id' => $userA->id,
            'email' => 'vip@client.com',
            'first_name' => 'VIP',
        ]);

        $suppressionA = Suppression::suppress($userA->id, 'blocked@test.com', 'manual', 'admin');

        $messageA = EmailMessage::create([
            'mailbox_id' => $mailboxA->id,
            'provider_message_id' => 'sec-msg-1',
            'thread_id' => 'sec-th-1',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'vip@client.com',
            'to_email' => $mailboxA->email_address,
            'subject' => 'Secret Deal',
            'received_at' => now(),
        ]);

        // User B attempts IDOR actions on User A's resources
        $this->actingAs($userB)->post(route('mailboxes.toggle-pause', $mailboxA))->assertStatus(403);
        $this->actingAs($userB)->delete(route('mailboxes.destroy', $mailboxA))->assertStatus(403);
        $this->actingAs($userB)->put(route('contacts.lists.update', $listA), ['name' => 'Hacked'])->assertStatus(403);
        $this->actingAs($userB)->delete(route('contacts.lists.destroy', $listA))->assertStatus(403);
        $this->actingAs($userB)->put(route('contacts.update', $contactA), ['first_name' => 'Hacked'])->assertStatus(403);
        $this->actingAs($userB)->delete(route('contacts.destroy', $contactA))->assertStatus(403);
        $this->actingAs($userB)->delete(route('suppressions.destroy', $suppressionA))->assertStatus(403);
        $this->actingAs($userB)->post(route('replies.toggle-read', $messageA))->assertStatus(403);
    }

    public function test_replies_feed_escapes_xss_payloads_safely(): void
    {
        $user = User::factory()->create();
        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'provider' => 'gmail',
            'email_address' => 'xss@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        EmailMessage::create([
            'mailbox_id' => $mailbox->id,
            'provider_message_id' => 'xss-1',
            'thread_id' => 'xss-th-1',
            'direction' => 'incoming',
            'classification' => 'human_reply',
            'from_email' => 'attacker@evil.test',
            'to_email' => $mailbox->email_address,
            'subject' => '<script>alert("xss")</script>',
            'body_snippet' => "Hello <script>alert('xss')</script> It&#39;s safe",
            'received_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('replies.index'));
        $response->assertStatus(200);
        $response->assertDontSee('<script>alert("xss")</script>', false);
        $response->assertDontSee("<script>alert('xss')</script>", false);
        $response->assertSee("It's safe", false);
    }

    public function test_csv_export_sanitizes_formula_injection(): void
    {
        $user = User::factory()->create();
        Contact::create([
            'user_id' => $user->id,
            'email' => 'formula@evil.test',
            'first_name' => '=cmd|"/C calc"!A0',
            'company' => '+SUM(1,2)',
        ]);

        $response = $this->actingAs($user)->get(route('contacts.export'));
        $response->assertStatus(200);

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=cmd|", $csv);
        $this->assertStringContainsString("'+SUM(1,2)", $csv);
    }

    public function test_mailbox_credentials_are_encrypted_at_rest(): void
    {
        $user = User::factory()->create();
        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'provider' => 'webmail',
            'email_address' => 'smtp@agency.test',
            'smtp_host' => 'smtp.hostinger.com',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'smtp_username' => 'smtp@agency.test',
            'encrypted_smtp_password' => 'SuperSecretSMTPPass123!',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $rawRow = DB::table('mailboxes')->where('id', $mailbox->id)->first();
        $this->assertNotEquals('SuperSecretSMTPPass123!', $rawRow->encrypted_smtp_password);
        $this->assertEquals('SuperSecretSMTPPass123!', $mailbox->fresh()->encrypted_smtp_password);
    }

    public function test_stale_sending_row_reconciles_without_duplicate_send(): void
    {
        $user = User::factory()->create();
        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'provider' => 'gmail',
            'email_address' => 'nodup@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $campaign = \App\Models\Campaign::create([
            'user_id' => $user->id,
            'name' => 'Idempotency Test',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $step = \App\Models\CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Hello',
            'body_template' => 'Body',
            'delay_days' => 0,
        ]);
        \App\Models\CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 2,
            'subject_template' => 'Follow-up',
            'body_template' => 'Body 2',
            'delay_days' => 3,
        ]);
        $contact = Contact::create(['user_id' => $user->id, 'email' => 'target@client.test']);
        $recipient = \App\Models\CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $staleSend = \App\Models\EmailSend::create([
            'campaign_recipient_id' => $recipient->id,
            'campaign_step_id' => $step->id,
            'mailbox_id' => $mailbox->id,
            'status' => 'sending',
            'rfc_message_id' => '<stale-123@agency.test>',
            'idempotency_key' => \App\Models\EmailSend::generateIdempotencyKey($recipient->id, $step->id),
            'attempted_at' => now()->subMinutes(10),
        ]);

        $mockProvider = \Mockery::mock(\App\Services\Mailboxes\MailboxProviderInterface::class);
        $mockProvider->shouldReceive('findSentByMessageId')
            ->once()
            ->with(\Mockery::type(Mailbox::class), '<stale-123@agency.test>')
            ->andReturn('gmail-msg-already-sent');
        $mockProvider->shouldNotReceive('send');
        $this->app->instance(\App\Services\Mailboxes\MailboxProviderInterface::class, $mockProvider);

        $result = app(\App\Services\Campaigns\CampaignSendingService::class)->sendNextStep($recipient, $mailbox);
        $this->assertFalse($result);
        $this->assertEquals('sent', $staleSend->fresh()->status);
        $this->assertEquals('gmail-msg-already-sent', $staleSend->fresh()->provider_message_id);
        $this->assertEquals('in_progress', $recipient->fresh()->status);
        $this->assertEquals(2, $recipient->fresh()->current_step_number);
        $this->assertNotNull($recipient->fresh()->next_step_due_at);
    }

    public function test_mailbox_cache_lock_prevents_overlapping_dispatch(): void
    {
        $user = User::factory()->create();
        $mailbox = Mailbox::create([
            'user_id' => $user->id,
            'provider' => 'gmail',
            'email_address' => 'lock@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $lock = \Illuminate\Support\Facades\Cache::lock("mailbox_dispatch_{$mailbox->id}", 60);
        $this->assertTrue($lock->get());

        try {
            $res = app(\App\Services\Campaigns\CampaignSendingService::class)->processMailboxQueue($mailbox);
            $this->assertEquals('locked', $res['status']);
        } finally {
            $lock->release();
        }
    }

    public function test_one_click_post_unsubscribe_works_without_csrf(): void
    {
        $user = User::factory()->create();
        $contact = Contact::create([
            'user_id' => $user->id,
            'email' => 'unsub-post@client.test',
        ]);

        $this->assertNotEmpty($contact->unsubscribe_token);

        $response = $this->post(route('unsubscribe', $contact->unsubscribe_token), [
            'List-Unsubscribe' => 'One-Click',
        ]);
        $response->assertStatus(200);

        $this->assertTrue(Suppression::isSuppressed($user->id, 'unsub-post@client.test'));
        $this->assertEquals('unsubscribed', $contact->fresh()->lead_status);
    }

    public function test_legacy_sha1_unsubscribe_still_works_and_oauth_rejects_bad_state(): void
    {
        $user = User::factory()->create();
        $contact = Contact::create([
            'user_id' => $user->id,
            'email' => 'legacy-sha1@client.test',
        ]);

        $sha1Token = sha1('legacy-sha1@client.test' . config('app.key'));
        $this->post(route('unsubscribe', $sha1Token))->assertStatus(200);
        $this->assertTrue(Suppression::isSuppressed($user->id, 'legacy-sha1@client.test'));

        // OAuth callback without matching state must be rejected
        $res = $this->actingAs($user)
            ->withSession(['google_oauth_state' => 'expected-secret-state'])
            ->get(route('mailboxes.callback', ['code' => 'fake-code', 'state' => 'tampered-state']));
        $res->assertRedirect(route('mailboxes.index'));
        $res->assertSessionHas('error');
    }

    public function test_gemini_api_key_is_sent_in_header_not_url(): void
    {
        \App\Models\SystemSetting::set('gemini_api_key', 'secret-header-key', 'string');
        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/*' => \Illuminate\Support\Facades\Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"subject":"Hi","body":"Test"}']]]]],
            ], 200),
        ]);

        app(\App\Services\Ai\GeminiService::class)->generateColdEmail('SEO', 'Clinics');

        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            return !str_contains($request->url(), 'key=')
                && $request->hasHeader('x-goog-api-key', 'secret-header-key');
        });
    }

    public function test_template_parser_escapes_html_in_variables_when_enabled(): void
    {
        $parser = new \App\Services\Campaigns\TemplateParserService();
        $rendered = $parser->parse(
            'Hello {{ first_name }} from {{ company | fallback }}',
            ['first_name' => 'John', 'company' => '<script>alert(1)</script>'],
            true
        );

        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $rendered);
    }
}
