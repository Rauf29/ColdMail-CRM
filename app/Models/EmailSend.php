<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EmailSend extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_recipient_id',
        'campaign_step_id',
        'ab_variant',
        'mailbox_id',
        'status',
        'scheduled_at',
        'attempted_at',
        'sent_at',
        'rfc_message_id',
        'provider_message_id',
        'thread_id',
        'idempotency_key',
        'error_code',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'attempted_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function campaignRecipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class);
    }

    public function campaignStep(): BelongsTo
    {
        return $this->belongsTo(CampaignStep::class);
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public static function generateIdempotencyKey(int $recipientId, int $stepId): string
    {
        return "send_{$recipientId}_{$stepId}_" . Str::random(16);
    }

    public static function generateRfcMessageId(string $domain = 'gmail.com'): string
    {
        $unique = Str::random(24);
        $time = time();
        return "<{$time}.{$unique}@{$domain}>";
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function isSending(): bool
    {
        return $this->status === 'sending';
    }
}
