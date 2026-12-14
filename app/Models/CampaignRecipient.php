<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CampaignRecipient extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'mailbox_id',
        'assigned_at',
        'status',
        'current_step_number',
        'next_step_due_at',
        'thread_id',
        'replied_at',
        'stopped_reason',
        'paused_reason',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'next_step_due_at' => 'datetime',
            'replied_at' => 'datetime',
            'current_step_number' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function emailSends(): HasMany
    {
        return $this->hasMany(EmailSend::class);
    }

    public function personalizationDrafts(): HasMany
    {
        return $this->hasMany(PersonalizationDraft::class);
    }

    public function currentStepDraft(?int $stepNumber = null): ?PersonalizationDraft
    {
        $step = $stepNumber ?? $this->current_step_number;
        return $this->personalizationDrafts()
            ->where('step_number', $step)
            ->latest()
            ->first();
    }

    public function isLockedToMailbox(): bool
    {
        return $this->mailbox_id !== null;
    }

    public function isReplied(): bool
    {
        return $this->status === 'replied';
    }

    public function isStopped(): bool
    {
        return in_array($this->status, ['replied', 'bounced', 'unsubscribed', 'completed']);
    }
}
