<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailboxDailyStat extends Model
{
    use HasFactory;

    protected $fillable = [
        'mailbox_id',
        'date',
        'sent_new',
        'sent_followup',
        'bounced',
        'errors',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'string',
            'sent_new' => 'integer',
            'sent_followup' => 'integer',
            'bounced' => 'integer',
            'errors' => 'integer',
        ];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function getTotalSentAttribute(): int
    {
        return $this->sent_new + $this->sent_followup;
    }
}
