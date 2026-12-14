<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'performed_by_user_id',
        'contact_id',
        'twilio_call_sid',
        'from_number',
        'to_number',
        'call_status',
        'duration_seconds',
        'disposition',
        'notes',
        'callback_at',
        'recording_url',
        'started_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'duration_seconds' => 'integer',
            'callback_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_user_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeToday($query)
    {
        return $query->whereDate('created_at', today());
    }

    public function getFormattedDurationAttribute(): string
    {
        $minutes = floor($this->duration_seconds / 60);
        $seconds = $this->duration_seconds % 60;
        return sprintf('%02d:%02d', $minutes, $seconds);
    }

    public function getDispositionBadgeAttribute(): array
    {
        return match ($this->disposition) {
            'interested' => [
                'label' => 'Interested ⭐',
                'class' => 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
            ],
            'connected' => [
                'label' => 'Connected 📞',
                'class' => 'bg-cyan-500/15 text-cyan-400 border-cyan-500/30',
            ],
            'gatekeeper' => [
                'label' => 'Gatekeeper 🛡️',
                'class' => 'bg-amber-500/15 text-amber-400 border-amber-500/30',
            ],
            'left_voicemail' => [
                'label' => 'Voicemail 📼',
                'class' => 'bg-sky-500/15 text-sky-400 border-sky-500/30',
            ],
            'no_answer' => [
                'label' => 'No Answer 📵',
                'class' => 'bg-slate-800 text-slate-400 border-slate-700',
            ],
            'not_interested' => [
                'label' => 'Not Interested ✖️',
                'class' => 'bg-rose-500/15 text-rose-400 border-rose-500/30',
            ],
            'callback' => [
                'label' => 'Callback 📅',
                'class' => 'bg-violet-500/15 text-violet-400 border-violet-500/30',
            ],
            'dnc' => [
                'label' => 'DNC 🚫',
                'class' => 'bg-red-950/60 text-red-400 border-red-700/50',
            ],
            'skipped' => [
                'label' => 'Skipped ⏭️',
                'class' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
            ],
            default => [
                'label' => ucfirst($this->disposition ?? 'Pending'),
                'class' => 'bg-slate-800 text-slate-300 border-slate-700',
            ],
        };
    }
}
