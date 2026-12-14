<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'status',
        'auto_enroll_list_id',
        'timezone',
        'sending_window_start',
        'sending_window_end',
        'sending_days',
        'stop_on_reply',
        'auto_reply_rule',
        'is_ai_personalized',
        'ai_master_prompt',
        'ai_service_pitch',
        'ai_tone',
        'start_at',
        'end_at',
    ];

    protected function casts(): array
    {
        return [
            'sending_days' => 'array',
            'stop_on_reply' => 'boolean',
            'is_ai_personalized' => 'boolean',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mailboxes(): BelongsToMany
    {
        return $this->belongsToMany(Mailbox::class, 'campaign_mailboxes');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(CampaignStep::class)->orderBy('step_number');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function personalizationDrafts(): HasMany
    {
        return $this->hasMany(PersonalizationDraft::class);
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function isWithinSendingWindow(): bool
    {
        // If no sending window or sending days are defined, allow sending at all times
        if (empty($this->sending_days) && empty($this->sending_window_start) && empty($this->sending_window_end)) {
            return true;
        }

        $tz = $this->timezone ?: 'UTC';
        try {
            $now = now()->setTimezone($tz);
        } catch (\Throwable) {
            $now = now();
        }

        // Check active days of week (1 = Monday, 7 = Sunday)
        if (!empty($this->sending_days) && is_array($this->sending_days)) {
            $currentDayOfWeek = (int) $now->isoFormat('E'); // 1 (Mon) through 7 (Sun)
            $allowedDays = array_map('intval', $this->sending_days);
            if (!in_array($currentDayOfWeek, $allowedDays, true)) {
                return false;
            }
        }

        // Check time window (e.g. 09:00:00 to 18:00:00)
        // Only enforce time window if specific sending days or explicit window is set
        if (!empty($this->sending_days) && !empty($this->sending_window_start) && !empty($this->sending_window_end)) {
            $currentTime = $now->format('H:i:s');
            $startTime = date('H:i:s', strtotime($this->sending_window_start));
            $endTime = date('H:i:s', strtotime($this->sending_window_end));

            if ($currentTime < $startTime || $currentTime > $endTime) {
                return false;
            }
        }

        return true;
    }
}
