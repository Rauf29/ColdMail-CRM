<?php

namespace Tests\Unit;

use App\Models\Mailbox;
use App\Models\MailboxDailyStat;
use App\Models\User;
use App\Services\Campaigns\RampService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RampServiceTest extends TestCase
{
    use RefreshDatabase;

    private RampService $service;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RampService();
        $this->user = User::create([
            'name' => 'Admin',
            'email' => 'admin@agency.com',
            'password' => 'secret123',
        ]);
    }

    public function test_initialize_ramp_sets_step_one_and_limit_ten(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
        ]);

        $this->service->initializeRamp($mailbox);

        $mailbox->refresh();
        $this->assertEquals(1, $mailbox->ramp_step);
        $this->assertEquals(10, $mailbox->daily_limit_current);
        $this->assertEquals(30, $mailbox->daily_limit_target);
        $this->assertNotNull($mailbox->ramp_started_at);
    }

    public function test_ramp_advances_when_healthy_and_utilized(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'ramp_step' => 1,
            'daily_limit_current' => 10,
            'connection_status' => 'connected',
        ]);

        // Create 3 active days with 10 sent per day (100% utilization, 0 bounces)
        for ($i = 1; $i <= 3; $i++) {
            MailboxDailyStat::create([
                'mailbox_id' => $mailbox->id,
                'date' => now()->subDays($i)->toDateString(),
                'sent_new' => 10,
                'bounced' => 0,
                'errors' => 0,
            ]);
        }

        $result = $this->service->advanceRamp($mailbox);

        $this->assertTrue($result['advanced']);
        $this->assertEquals(2, $result['new_step']);
        $this->assertEquals(15, $result['new_limit']);
        $this->assertEquals(15, $mailbox->fresh()->daily_limit_current);
    }

    public function test_ramp_steps_back_on_high_bounce_rate(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'ramp_step' => 2,
            'daily_limit_current' => 15,
            'connection_status' => 'connected',
        ]);

        // 3 days where bounce rate is high (e.g. 5 bounces out of 30 sends = 16.7%)
        for ($i = 1; $i <= 3; $i++) {
            MailboxDailyStat::create([
                'mailbox_id' => $mailbox->id,
                'date' => now()->subDays($i)->toDateString(),
                'sent_new' => 10,
                'bounced' => 2, // high bounce
                'errors' => 0,
            ]);
        }

        $result = $this->service->advanceRamp($mailbox);

        $this->assertFalse($result['advanced']);
        $this->assertTrue($result['stepped_back'] ?? false);
        $this->assertEquals(1, $mailbox->fresh()->ramp_step);
        $this->assertEquals(10, $mailbox->fresh()->daily_limit_current);
    }

    public function test_ramp_never_auto_exceeds_thirty(): void
    {
        $mailbox = Mailbox::create([
            'user_id' => $this->user->id,
            'email_address' => 'sender@gmail.com',
            'ramp_step' => 5,
            'daily_limit_current' => 30,
            'connection_status' => 'connected',
        ]);

        $result = $this->service->advanceRamp($mailbox);

        $this->assertFalse($result['advanced']);
        $this->assertStringContainsString('max limit', $result['reason']);
        $this->assertEquals(30, $mailbox->fresh()->daily_limit_current);
    }
}
