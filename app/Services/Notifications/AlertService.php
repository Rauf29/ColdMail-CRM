<?php

namespace App\Services\Notifications;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AlertService
{
    /**
     * Send dual alert to configured Telegram Bot and/or Discord Webhook.
     */
    public function sendAlert(string $title, string $message, string $level = 'info'): array
    {
        $emoji = match ($level) {
            'danger' => '🚨',
            'warning' => '⚠️',
            'success' => '✅',
            default => '🔔',
        };

        $formattedText = "{$emoji} *{$title}*\n\n{$message}";

        $results = [
            'telegram' => $this->sendTelegram($formattedText),
            'discord' => $this->sendDiscord($title, $message, $level),
        ];

        return $results;
    }

    /**
     * Alert when a prospective lead replies to an outreach campaign.
     */
    public function sendReplyAlert(string $leadEmail, string $mailboxEmail, string $campaignName, string $snippet, ?string $threadId = null): array
    {
        $title = "Hot Lead Replied!";
        $message = "Lead: *{$leadEmail}*\nCampaign: *{$campaignName}*\nSent via: *{$mailboxEmail}*\n\nSnippet:\n_{$snippet}_";

        if ($threadId) {
            $gmailUrl = "https://mail.google.com/mail/u/{$mailboxEmail}/#all/{$threadId}";
            $message .= "\n\n🔗 [Open in Gmail]({$gmailUrl})";
        }

        return $this->sendAlert($title, $message, 'success');
    }

    /**
     * Alert when a mailbox needs attention (disconnected, suspended, rate-limited).
     */
    public function sendMailboxAlert(string $mailboxEmail, string $status, string $reason): array
    {
        $title = "Mailbox Warning: {$status}";
        $message = "Mailbox: *{$mailboxEmail}*\nStatus: *{$status}*\nReason: {$reason}\n\nPlease check your account settings.";

        return $this->sendAlert($title, $message, 'warning');
    }

    /**
     * Alert when campaign bounce rate spikes.
     */
    public function sendBounceAlert(string $campaignName, float $bounceRate): array
    {
        $title = "Campaign Bounce Spike!";
        $message = "Campaign: *{$campaignName}*\nBounce Rate: *{$bounceRate}%*\n\nCampaign has been auto-paused to protect your sender reputation.";

        return $this->sendAlert($title, $message, 'danger');
    }

    protected function sendTelegram(string $text): bool
    {
        $token = SystemSetting::get('telegram_bot_token') ?: config('services.telegram.bot_token', env('TELEGRAM_BOT_TOKEN'));
        $chatId = SystemSetting::get('telegram_chat_id') ?: config('services.telegram.chat_id', env('TELEGRAM_CHAT_ID'));

        if (!$token || !$chatId) {
            return false;
        }

        try {
            $response = Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'Markdown',
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning("Telegram alert failed: " . $e->getMessage());
            return false;
        }
    }

    protected function sendDiscord(string $title, string $description, string $level = 'info'): bool
    {
        $webhookUrl = SystemSetting::get('discord_webhook_url') ?: config('services.discord.webhook_url', env('DISCORD_WEBHOOK_URL'));

        if (!$webhookUrl) {
            return false;
        }

        $color = match ($level) {
            'danger' => 15158332, // Red
            'warning' => 15105570, // Orange
            'success' => 3066993,  // Green
            default => 3447003,   // Blue
        };

        try {
            $response = Http::timeout(5)->post($webhookUrl, [
                'embeds' => [
                    [
                        'title' => $title,
                        'description' => $description,
                        'color' => $color,
                        'timestamp' => now()->toIso8601String(),
                    ]
                ]
            ]);

            return $response->successful();
        } catch (\Throwable $e) {
            Log::warning("Discord alert failed: " . $e->getMessage());
            return false;
        }
    }
}
