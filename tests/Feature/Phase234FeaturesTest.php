<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CampaignStep;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\EmailMessage;
use App\Models\EmailSend;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\Campaigns\CampaignSendingService;
use App\Services\Mailboxes\MailboxProviderInterface;
use App\Services\Notifications\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

class Phase234FeaturesTest extends TestCase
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
            'email_address' => 'p234@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 15,
            'daily_limit_target' => 30,
        ]);
    }

    public function test_ai_reply_classification_handles_interested_and_ooo(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'Dental US',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);

        $cInterested = Contact::create(['user_id' => $this->user->id, 'email' => 'doc1@clinic.test']);
        $rInterested = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $cInterested->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'thread_id' => 'th-int-1',
            'current_step_number' => 1,
        ]);

        $cOoo = Contact::create(['user_id' => $this->user->id, 'email' => 'doc2@clinic.test']);
        $rOoo = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $cOoo->id,
            'mailbox_id' => $this->mailbox->id,
            'status' => 'in_progress',
            'thread_id' => 'th-ooo-1',
            'next_step_due_at' => now(),
            'current_step_number' => 2,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('syncReplies')->once()->andReturn([
            'success' => true,
            'messages' => [
                [
                    'provider_message_id' => 'int-1',
                    'thread_id' => 'th-int-1',
                    'from' => 'Dr. Smith <doc1@clinic.test>',
                    'subject' => 'Re: Dental SEO',
                    'snippet' => 'Yes, interested! Can we schedule a call Tuesday?',
                ],
                [
                    'provider_message_id' => 'ooo-1',
                    'thread_id' => 'th-ooo-1',
                    'from' => 'Dr. Lee <doc2@clinic.test>',
                    'subject' => 'Out of Office Auto-Reply',
                    'snippet' => 'I am away on vacation until next week.',
                ],
            ],
        ]);
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $mockAlert = Mockery::mock(AlertService::class);
        $mockAlert->shouldReceive('sendReplyAlert')
            ->once()
            ->with('doc1@clinic.test', 'p234@agency.test', Mockery::on(fn ($n) => str_contains($n, 'INTERESTED')), Mockery::any(), 'th-int-1')
            ->andReturn(['telegram' => true, 'discord' => false]);
        $this->app->instance(AlertService::class, $mockAlert);

        $this->artisan('mailboxes:sync')->assertExitCode(0);

        $this->assertEquals('interested', $cInterested->fresh()->lead_status);
        $this->assertEquals('interested', EmailMessage::where('provider_message_id', 'int-1')->value('ai_intent'));
        $this->assertEquals('out_of_office', EmailMessage::where('provider_message_id', 'ooo-1')->value('ai_intent'));
        $this->assertTrue($rOoo->fresh()->next_step_due_at->gt(now()->addDays(4)));
    }

    public function test_recipient_timezone_skips_outside_local_business_hours(): void
    {
        // Find a timezone whose current hour is outside 08:00-17:00
        $offHoursTz = null;
        foreach (['America/New_York', 'Asia/Tokyo', 'Europe/London', 'Australia/Sydney', 'Pacific/Honolulu'] as $tz) {
            $hr = (int) now()->setTimezone($tz)->format('G');
            if ($hr < 8 || $hr >= 17) {
                $offHoursTz = $tz;
                break;
            }
        }
        $this->assertNotNull($offHoursTz);

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'TZ Test',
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

        $contact = Contact::create([
            'user_id' => $this->user->id,
            'email' => 'night@client.test',
            'timezone' => $offHoursTz,
        ]);
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => 'queued',
            'current_step_number' => 1,
        ]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldNotReceive('send');
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $sent = app(CampaignSendingService::class)->sendNextStep($recipient, $this->mailbox);
        $this->assertFalse($sent);
    }

    public function test_timezone_gating_avoids_head_of_line_blocking_in_queue(): void
    {
        $offHoursTz = null;
        $inHoursTz = null;
        foreach (['America/New_York', 'Asia/Tokyo', 'Europe/London', 'Australia/Sydney', 'Pacific/Honolulu'] as $tz) {
            $hr = (int) now()->setTimezone($tz)->format('G');
            if ($hr < 8 || $hr >= 17) {
                $offHoursTz ??= $tz;
            } else {
                $inHoursTz ??= $tz;
            }
        }
        if (!$offHoursTz || !$inHoursTz) {
            $this->markTestSkipped('Could not find both in-hours and off-hours timezones simultaneously.');
        }

        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'No HOL Blocking',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $campaign->mailboxes()->attach($this->mailbox->id);
        CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Hi',
            'body_template' => 'Body',
            'delay_days' => 0,
        ]);

        $cNightLeads = [];
        for ($n = 0; $n < 6; $n++) {
            $cNight = Contact::create(['user_id' => $this->user->id, 'email' => "night{$n}@tz.test", 'timezone' => $offHoursTz]);
            $cNightLeads[] = CampaignRecipient::create(['campaign_id' => $campaign->id, 'contact_id' => $cNight->id, 'status' => 'queued', 'current_step_number' => 1]);
        }

        $cDay = Contact::create(['user_id' => $this->user->id, 'email' => 'day1@tz.test', 'timezone' => $inHoursTz]);
        $rDay = CampaignRecipient::create(['campaign_id' => $campaign->id, 'contact_id' => $cDay->id, 'status' => 'queued', 'current_step_number' => 1]);

        $mockProvider = Mockery::mock(MailboxProviderInterface::class);
        $mockProvider->shouldReceive('send')->once()->andReturn(new \App\Services\Mailboxes\SendResult(
            success: true,
            providerMessageId: 'ok-day-1',
            threadId: 'th-day-1'
        ));
        $this->app->instance(MailboxProviderInterface::class, $mockProvider);

        $res = app(CampaignSendingService::class)->processMailboxQueue($this->mailbox, 1);
        $this->assertEquals(1, $res['sent']);
        $this->assertNull($cNightLeads[0]->fresh()->mailbox_id);
        $this->assertEquals($this->mailbox->id, $rDay->fresh()->mailbox_id);
    }

    public function test_rate_limited_mailbox_auto_recovers_with_exponential_backoff(): void
    {
        // Hit 2 requires 6 hours -> after 3 hours should stay rate_limited
        $this->mailbox->update([
            'connection_status' => 'rate_limited',
            'paused_reason' => '429 temporary limit',
            'rate_limit_hits' => 2,
            'rate_limited_at' => now()->subHours(3),
        ]);

        $this->artisan('campaign:dispatch')->assertExitCode(0);
        $this->assertEquals('rate_limited', $this->mailbox->fresh()->connection_status);

        // After 7 hours (>= 6h backoff), hit 2 recovers
        $this->mailbox->update(['rate_limited_at' => now()->subHours(7)]);
        $this->artisan('campaign:dispatch')->assertExitCode(0);

        $this->assertEquals('connected', $this->mailbox->fresh()->connection_status);
        $this->assertNull($this->mailbox->fresh()->paused_reason);
    }

    public function test_contact_timeline_and_analytics_pages_load(): void
    {
        $list = ContactList::create(['user_id' => $this->user->id, 'name' => 'Dentists']);
        $contact = Contact::create(['user_id' => $this->user->id, 'email' => 'timeline@clinic.test']);
        $list->contacts()->attach($contact->id);

        $this->actingAs($this->user)->get(route('contacts.show', $contact))
            ->assertStatus(200)
            ->assertSee('timeline@clinic.test')
            ->assertSee('Email Conversation Timeline');

        $this->actingAs($this->user)->post(route('contacts.timeline-meta', $contact), [
            'lead_status' => 'interested',
            'timezone' => 'America/New_York',
            'notes' => 'Follow up Friday',
        ])->assertRedirect();

        $this->assertEquals('America/New_York', $contact->fresh()->timezone);

        $res = $this->actingAs($this->user)->get(route('analytics.index'));
        $res->assertStatus(200)
            ->assertSee('Outreach Analytics Breakdown')
            ->assertSee('Dentists')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_ab_auto_winner_picks_winning_subject_variant(): void
    {
        $campaign = Campaign::create([
            'user_id' => $this->user->id,
            'name' => 'AB Winner',
            'status' => 'running',
            'timezone' => 'UTC',
        ]);
        $step = CampaignStep::create([
            'campaign_id' => $campaign->id,
            'step_number' => 1,
            'subject_template' => 'Subject A',
            'subject_b_template' => 'Subject B',
            'body_template' => 'Body',
            'delay_days' => 0,
        ]);

        // Create 10 sends for A (0 replies) and 10 sends for B (3 replies = 30% > 0%)
        for ($i = 0; $i < 10; $i++) {
            $cA = Contact::create(['user_id' => $this->user->id, 'email' => "a{$i}@test.com"]);
            $rA = CampaignRecipient::create(['campaign_id' => $campaign->id, 'contact_id' => $cA->id, 'status' => 'completed', 'current_step_number' => 1]);
            EmailSend::create([
                'campaign_recipient_id' => $rA->id,
                'campaign_step_id' => $step->id,
                'mailbox_id' => $this->mailbox->id,
                'ab_variant' => 'A',
                'status' => 'sent',
                'rfc_message_id' => "<a{$i}@test.com>",
                'idempotency_key' => "k-a-{$i}",
            ]);

            $cB = Contact::create(['user_id' => $this->user->id, 'email' => "b{$i}@test.com"]);
            $rB = CampaignRecipient::create(['campaign_id' => $campaign->id, 'contact_id' => $cB->id, 'status' => $i < 3 ? 'replied' : 'completed', 'current_step_number' => 1]);
            EmailSend::create([
                'campaign_recipient_id' => $rB->id,
                'campaign_step_id' => $step->id,
                'mailbox_id' => $this->mailbox->id,
                'ab_variant' => 'B',
                'status' => 'sent',
                'rfc_message_id' => "<b{$i}@test.com>",
                'idempotency_key' => "k-b-{$i}",
            ]);
        }

        $winner = app(CampaignSendingService::class)->pickAbWinner($step, 10);
        $this->assertEquals('B', $winner);
    }

    public function test_encrypted_database_backup_command_creates_valid_encrypted_snapshot(): void
    {
        $backupDir = storage_path('app/backups');
        $before = File::exists($backupDir) ? File::files($backupDir) : [];

        $this->artisan('db:backup')->assertExitCode(0);

        $after = File::files($backupDir);
        $this->assertGreaterThan(count($before), count($after));

        $latest = collect($after)->sortByDesc(fn ($f) => $f->getMTime())->first();
        $decrypted = json_decode(gzdecode(base64_decode(Crypt::decryptString(File::get($latest->getPathname())))), true);

        $this->assertIsArray($decrypted);
        $this->assertArrayHasKey('tables', $decrypted);
        $this->assertArrayHasKey('mailboxes', $decrypted['tables']);

        // Test db:restore round-trip
        $c = Contact::create(['user_id' => $this->user->id, 'email' => 'restore-check@test.com']);
        $this->artisan('db:backup')->assertExitCode(0);
        $allBackups = collect(File::files($backupDir))->sortByDesc(fn ($f) => $f->getMTime());
        $restoreFile = $allBackups->first();

        $c->delete();
        $this->assertDatabaseMissing('contacts', ['email' => 'restore-check@test.com']);

        $this->artisan('db:restore', ['file' => $restoreFile->getFilename(), '--force' => true])
            ->assertExitCode(0);
        $this->assertDatabaseHas('contacts', ['email' => 'restore-check@test.com']);

        // Clean up test backup files
        File::delete($latest->getPathname());
        if ($restoreFile->getPathname() !== $latest->getPathname()) {
            File::delete($restoreFile->getPathname());
        }
    }

    public function test_csv_import_infers_contact_timezone_from_state_phone_and_domain(): void
    {
        $tmpCsv = tempnam(sys_get_temp_dir(), 'tzcsv_');
        file_put_contents($tmpCsv, "email,first_name,state,website,phone\nny@clinic.com,Bob,NY,https://bobdental.com,\nuk@clinic.co.uk,Sue,,https://suedental.co.uk,\nau@clinic.com,Tom,,,+61 412 345 678\n");

        app(\App\Services\Contacts\ContactImportService::class)->importFromCsv(
            $this->user,
            $tmpCsv,
            ['email' => 'email', 'first_name' => 'first_name', 'website' => 'website']
        );
        unlink($tmpCsv);

        $this->assertEquals('America/New_York', Contact::where('email', 'ny@clinic.com')->value('timezone'));
        $this->assertEquals('Europe/London', Contact::where('email', 'uk@clinic.co.uk')->value('timezone'));
        $this->assertEquals('Australia/Sydney', Contact::where('email', 'au@clinic.com')->value('timezone'));
    }

    public function test_webmail_sync_reports_clear_error_when_imap_missing_or_unconfigured(): void
    {
        $webmail = Mailbox::create([
            'user_id' => $this->user->id,
            'provider' => 'webmail',
            'email_address' => 'noimap@agency.test',
            'connection_status' => 'connected',
            'daily_limit_current' => 10,
            'daily_limit_target' => 30,
        ]);

        $res = app(\App\Services\Mailboxes\WebmailSmtpAdapter::class)->syncReplies($webmail);
        $this->assertFalse($res['success']);
        $this->assertNotEmpty($res['error']);
    }
}
