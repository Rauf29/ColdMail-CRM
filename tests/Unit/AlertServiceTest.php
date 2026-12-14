<?php

namespace Tests\Unit;

use App\Models\SystemSetting;
use App\Services\Notifications\AlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AlertServiceTest extends TestCase
{
    use RefreshDatabase;

    private AlertService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new AlertService();
    }

    public function test_it_dispatches_telegram_and_discord_when_configured(): void
    {
        SystemSetting::set('telegram_bot_token', 'fake_token_123');
        SystemSetting::set('telegram_chat_id', 'fake_chat_456');
        SystemSetting::set('discord_webhook_url', 'https://discord.com/api/webhooks/fake/webhook');

        Http::fake([
            'https://api.telegram.org/*' => Http::response(['ok' => true], 200),
            'https://discord.com/api/webhooks/*' => Http::response([], 204),
        ]);

        $res = $this->service->sendReplyAlert(
            'founder@startup.io',
            'sender@gmail.com',
            'SaaS Outreach Q4',
            'Interested, let us set up a call',
            'thread_abc_123'
        );

        $this->assertTrue($res['telegram']);
        $this->assertTrue($res['discord']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && str_contains($request['text'], 'founder@startup.io')
                && str_contains($request['text'], 'Open in Gmail');
        });

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'discord.com')
                && str_contains($request['embeds'][0]['title'], 'Hot Lead Replied');
        });
    }

    public function test_it_fails_gracefully_when_unconfigured_without_errors(): void
    {
        // No settings configured
        $res = $this->service->sendAlert('Test Title', 'Test Message');

        $this->assertFalse($res['telegram']);
        $this->assertFalse($res['discord']);
    }
}
