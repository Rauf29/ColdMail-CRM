<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalizationDraft extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'campaign_recipient_id',
        'contact_id',
        'step_number',
        'subject',
        'body',
        'opening_hook',
        'opportunity_angle',
        'cta',
        'referenced_competitor',
        'referenced_audit_issue',
        'review_status',
        'validation_passed',
        'validation_notes',
        'ai_model',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'validation_passed' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(CampaignRecipient::class, 'campaign_recipient_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function isApproved(): bool
    {
        return $this->review_status === 'approved';
    }

    public function approve(): void
    {
        $this->update([
            'review_status' => 'approved',
            'approved_at' => now(),
        ]);
    }

    public function reject(): void
    {
        $this->update([
            'review_status' => 'rejected',
        ]);
    }
}
