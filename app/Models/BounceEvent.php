<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BounceEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'email_send_id',
        'mailbox_id',
        'recipient_email',
        'bounce_type',
        'status_code',
        'diagnostic_code',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'detected_at' => 'datetime',
        ];
    }

    public function emailSend(): BelongsTo
    {
        return $this->belongsTo(EmailSend::class);
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function isHardBounce(): bool
    {
        return $this->bounce_type === 'hard';
    }
}
