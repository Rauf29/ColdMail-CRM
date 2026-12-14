<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'mailbox_id',
        'contact_id',
        'provider_message_id',
        'thread_id',
        'rfc_message_id',
        'in_reply_to',
        'direction',
        'classification',
        'ai_intent',
        'is_read',
        'from_email',
        'from_name',
        'to_email',
        'subject',
        'body_snippet',
        'received_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'received_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function isHumanReply(): bool
    {
        return $this->classification === 'human_reply';
    }

    public function isBounce(): bool
    {
        return $this->classification === 'bounce';
    }

    public function isAutoReply(): bool
    {
        return $this->classification === 'auto_reply';
    }

    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function markAsRead(): void
    {
        $this->update([
            'is_read' => true,
            'read_at' => now(),
        ]);
    }

    public function markAsUnread(): void
    {
        $this->update([
            'is_read' => false,
            'read_at' => null,
        ]);
    }

    public function toggleRead(): bool
    {
        if ($this->is_read) {
            $this->markAsUnread();
            return false;
        } else {
            $this->markAsRead();
            return true;
        }
    }
}
