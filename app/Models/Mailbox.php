<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mailbox extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'provider',
        'email_address',
        'from_name',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'encrypted_smtp_password',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'encrypted_imap_password',
        'connection_status',
        'encrypted_access_token',
        'encrypted_refresh_token',
        'token_expires_at',
        'daily_limit_current',
        'daily_limit_target',
        'custom_cap',
        'signature',
        'ramp_step',
        'ramp_started_at',
        'ramp_paused_reason',
        'min_interval_seconds',
        'warmup_confirmed_at',
        'last_synced_at',
        'last_history_id',
        'paused_reason',
        'rate_limited_at',
        'rate_limit_hits',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_access_token' => 'encrypted',
            'encrypted_refresh_token' => 'encrypted',
            'encrypted_smtp_password' => 'encrypted',
            'encrypted_imap_password' => 'encrypted',
            'token_expires_at' => 'datetime',
            'ramp_started_at' => 'datetime',
            'warmup_confirmed_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'rate_limited_at' => 'datetime',
            'rate_limit_hits' => 'integer',
            'daily_limit_current' => 'integer',
            'daily_limit_target' => 'integer',
            'custom_cap' => 'integer',
            'ramp_step' => 'integer',
            'min_interval_seconds' => 'integer',
            'smtp_port' => 'integer',
            'imap_port' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->user_id ? $this->belongsTo(User::class) : null;
    }

    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'campaign_mailboxes');
    }

    public function dailyStats(): HasMany
    {
        return $this->hasMany(MailboxDailyStat::class);
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function emailSends(): HasMany
    {
        return $this->hasMany(EmailSend::class);
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function getEffectiveDailyLimitAttribute(): int
    {
        return $this->custom_cap !== null ? $this->custom_cap : min($this->daily_limit_current, 30);
    }

    public function isHealthy(): bool
    {
        return $this->connection_status === 'connected';
    }

    public function todayStats(): MailboxDailyStat
    {
        return $this->dailyStats()->firstOrCreate(
            ['date' => now()->toDateString()],
            ['sent_new' => 0, 'sent_followup' => 0, 'bounced' => 0, 'errors' => 0]
        );
    }

    /**
     * Compute 0-100 health score from connection status, 7-day bounce rate, and errors.
     */
    public function getHealthScoreAttribute(): int
    {
        $score = 100;

        if (in_array($this->connection_status, ['needs_reauth', 'rate_limited', 'suspended'], true)) {
            $score -= 40;
        } elseif ($this->connection_status === 'paused') {
            $score -= 15;
        }

        $recentStats = $this->dailyStats()
            ->where('date', '>=', now()->subDays(6)->toDateString())
            ->get();

        $totalSent = $recentStats->sum(fn ($s) => $s->sent_new + $s->sent_followup);
        $totalBounced = $recentStats->sum('bounced');
        $totalErrors = $recentStats->sum('errors');

        if ($totalSent > 0) {
            $bounceRate = ($totalBounced / $totalSent) * 100;
            $score -= min(40, (int) round($bounceRate * 8));
        }

        if ($totalErrors > 0) {
            $score -= min(25, $totalErrors * 5);
        }

        return max(0, min(100, $score));
    }
}
