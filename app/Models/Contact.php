<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'assigned_to',
        'email',
        'first_name',
        'last_name',
        'company',
        'website',
        'phone',
        'call_disposition',
        'last_called_at',
        'callback_scheduled_at',
        'timezone',
        'custom_variables',
        'validation_status',
        'unsubscribe_token',
        'lead_status',
        'tags',
        'notes',
        'follow_up_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Contact $contact) {
            if (empty($contact->unsubscribe_token) && !empty($contact->email)) {
                $contact->unsubscribe_token = self::generateUnsubscribeToken($contact->email);
            }
        });
    }

    public static function generateUnsubscribeToken(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }

    protected function casts(): array
    {
        return [
            'custom_variables' => 'array',
            'tags' => 'array',
            'follow_up_at' => 'datetime',
            'last_called_at' => 'datetime',
            'callback_scheduled_at' => 'datetime',
        ];
    }

    public function resolveTimezone(): ?string
    {
        if (!empty($this->timezone)) {
            return $this->timezone;
        }

        return self::inferTimezone(null, $this->custom_variables ?? [], $this->website, $this->phone);
    }

    public function isWithinLocalBusinessHours(int $startHour = 8, int $endHour = 17): bool
    {
        $tz = $this->resolveTimezone();
        if (empty($tz)) {
            return true;
        }

        try {
            $localNow = now()->setTimezone($tz);
            $hour = (int) $localNow->format('G');
            return $hour >= $startHour && $hour < $endHour;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Return all distinct contact timezones currently within local business hours.
     */
    public static function activeBusinessHourTimezones(int $startHour = 8, int $endHour = 17): array
    {
        $timezones = self::whereNotNull('timezone')
            ->where('timezone', '!=', '')
            ->distinct()
            ->pluck('timezone');

        $active = [];
        foreach ($timezones as $tz) {
            try {
                $hour = (int) now()->setTimezone($tz)->format('G');
                if ($hour >= $startHour && $hour < $endHour) {
                    $active[] = $tz;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $active;
    }

    /**
     * Best-effort timezone inference from explicit column, full address/state/city, phone prefix, or website TLD.
     */
    public static function inferTimezone(?string $explicitTz = null, array $customVars = [], ?string $website = null, ?string $phone = null): ?string
    {
        if (!empty($explicitTz)) {
            $explicitTz = trim($explicitTz);
            if (in_array($explicitTz, timezone_identifiers_list(), true)) {
                return $explicitTz;
            }
        }

        // Normalize custom variables lookup keys to lowercase
        $lowerVars = [];
        foreach ($customVars as $k => $v) {
            $lowerVars[strtolower(trim((string) $k))] = is_scalar($v) ? (string) $v : '';
        }

        $locationParts = array_filter([
            $lowerVars['address'] ?? '',
            $lowerVars['full_address'] ?? '',
            $lowerVars['full address'] ?? '',
            $lowerVars['country'] ?? '',
            $lowerVars['state'] ?? '',
            $lowerVars['region'] ?? '',
            $lowerVars['city'] ?? '',
            $lowerVars['actual city'] ?? '',
            $lowerVars['actual_city'] ?? '',
            $lowerVars['search location'] ?? '',
            $lowerVars['search_location'] ?? '',
            $lowerVars['target location'] ?? '',
            $lowerVars['target_location'] ?? '',
            $lowerVars['location'] ?? '',
        ]);
        $rawHaystack = implode(' ', $locationParts);
        $haystack = strtolower($rawHaystack);

        // 1. Match explicit US 2-letter state codes in addresses (e.g. ", TX 75068" or ", FL, United States" or standalone "NY")
        $usStateCodes = [
            'CT' => 'America/New_York', 'DE' => 'America/New_York', 'DC' => 'America/New_York',
            'FL' => 'America/New_York', 'GA' => 'America/New_York', 'IN' => 'America/New_York',
            'ME' => 'America/New_York', 'MD' => 'America/New_York', 'MA' => 'America/New_York',
            'MI' => 'America/New_York', 'NH' => 'America/New_York', 'NJ' => 'America/New_York',
            'NY' => 'America/New_York', 'NC' => 'America/New_York', 'OH' => 'America/New_York',
            'PA' => 'America/New_York', 'RI' => 'America/New_York', 'SC' => 'America/New_York',
            'VT' => 'America/New_York', 'VA' => 'America/New_York', 'WV' => 'America/New_York',
            'AL' => 'America/Chicago', 'AR' => 'America/Chicago', 'IL' => 'America/Chicago',
            'IA' => 'America/Chicago', 'KS' => 'America/Chicago', 'KY' => 'America/Chicago',
            'LA' => 'America/Chicago', 'MN' => 'America/Chicago', 'MS' => 'America/Chicago',
            'MO' => 'America/Chicago', 'NE' => 'America/Chicago', 'ND' => 'America/Chicago',
            'OK' => 'America/Chicago', 'SD' => 'America/Chicago', 'TN' => 'America/Chicago',
            'TX' => 'America/Chicago', 'WI' => 'America/Chicago',
            'CO' => 'America/Denver', 'ID' => 'America/Denver', 'MT' => 'America/Denver',
            'NM' => 'America/Denver', 'UT' => 'America/Denver', 'WY' => 'America/Denver',
            'AZ' => 'America/Phoenix',
            'CA' => 'America/Los_Angeles', 'NV' => 'America/Los_Angeles',
            'OR' => 'America/Los_Angeles', 'WA' => 'America/Los_Angeles',
            'AK' => 'America/Anchorage',
            'HI' => 'Pacific/Honolulu',
        ];

        $explicitStateField = strtoupper(trim($lowerVars['state'] ?? ''));
        if ($explicitStateField !== '' && isset($usStateCodes[$explicitStateField])) {
            return $usStateCodes[$explicitStateField];
        }

        // Match uppercase state code in formatted addresses: ", TX 76117", ", FL,", or " TX 75068"
        if (preg_match('/(?:,\s*|\b)([A-Z]{2})(?=\s+\d{5}\b|\s*,|\s*$)/', $rawHaystack, $m)) {
            if (isset($usStateCodes[$m[1]])) {
                return $usStateCodes[$m[1]];
            }
        }

        // 2. Match full state/country/major city names case-insensitively
        $fullLocationMap = [
            'texas' => 'America/Chicago', 'fort worth' => 'America/Chicago', 'dallas' => 'America/Chicago', 'houston' => 'America/Chicago', 'austin' => 'America/Chicago', 'san antonio' => 'America/Chicago', 'rockwall' => 'America/Chicago', 'little elm' => 'America/Chicago',
            'illinois' => 'America/Chicago', 'chicago' => 'America/Chicago', 'minnesota' => 'America/Chicago', 'wisconsin' => 'America/Chicago', 'alabama' => 'America/Chicago', 'arkansas' => 'America/Chicago', 'iowa' => 'America/Chicago', 'kansas' => 'America/Chicago', 'louisiana' => 'America/Chicago', 'mississippi' => 'America/Chicago', 'missouri' => 'America/Chicago', 'nebraska' => 'America/Chicago', 'oklahoma' => 'America/Chicago', 'tennessee' => 'America/Chicago', 'kentucky' => 'America/Chicago',
            'florida' => 'America/New_York', 'miami' => 'America/New_York', 'orlando' => 'America/New_York', 'tampa' => 'America/New_York', 'port st. lucie' => 'America/New_York', 'port st lucie' => 'America/New_York',
            'new york' => 'America/New_York', 'georgia' => 'America/New_York', 'atlanta' => 'America/New_York', 'massachusetts' => 'America/New_York', 'boston' => 'America/New_York', 'new jersey' => 'America/New_York', 'pennsylvania' => 'America/New_York', 'ohio' => 'America/New_York', 'north carolina' => 'America/New_York', 'south carolina' => 'America/New_York', 'virginia' => 'America/New_York', 'maryland' => 'America/New_York', 'michigan' => 'America/New_York', 'indiana' => 'America/New_York', 'connecticut' => 'America/New_York', 'maine' => 'America/New_York',
            'california' => 'America/Los_Angeles', 'los angeles' => 'America/Los_Angeles', 'san francisco' => 'America/Los_Angeles', 'san diego' => 'America/Los_Angeles', 'washington' => 'America/Los_Angeles', 'seattle' => 'America/Los_Angeles', 'oregon' => 'America/Los_Angeles', 'nevada' => 'America/Los_Angeles', 'las vegas' => 'America/Los_Angeles',
            'colorado' => 'America/Denver', 'denver' => 'America/Denver', 'utah' => 'America/Denver', 'new mexico' => 'America/Denver', 'idaho' => 'America/Denver', 'montana' => 'America/Denver', 'wyoming' => 'America/Denver',
            'arizona' => 'America/Phoenix', 'phoenix' => 'America/Phoenix',
            'alaska' => 'America/Anchorage',
            'hawaii' => 'Pacific/Honolulu',
            'united kingdom' => 'Europe/London', 'uk' => 'Europe/London', 'london' => 'Europe/London',
            'australia' => 'Australia/Sydney', 'sydney' => 'Australia/Sydney', 'melbourne' => 'Australia/Melbourne',
            'canada' => 'America/Toronto', 'toronto' => 'America/Toronto', 'vancouver' => 'America/Vancouver',
        ];

        foreach ($fullLocationMap as $token => $tz) {
            if (preg_match('/\b' . preg_quote($token, '/') . '\b/', $haystack)) {
                return $tz;
            }
        }

        // 3. Fallback to phone prefix
        $rawPhone = $phone ?: ($lowerVars['phone'] ?? '');
        $cleanPhone = preg_replace('/\s+/', '', (string) $rawPhone);
        if (str_starts_with($cleanPhone, '+44')) return 'Europe/London';
        if (str_starts_with($cleanPhone, '+61')) return 'Australia/Sydney';
        if (str_starts_with($cleanPhone, '+1')) return 'America/New_York';

        // 4. Fallback to website TLD
        $host = strtolower((string) parse_url((string) $website, PHP_URL_HOST));
        if (str_ends_with($host, '.co.uk') || str_ends_with($host, '.uk')) return 'Europe/London';
        if (str_ends_with($host, '.com.au') || str_ends_with($host, '.au')) return 'Australia/Sydney';
        if (str_ends_with($host, '.ca')) return 'America/Toronto';
        if (str_ends_with($host, '.de')) return 'Europe/Berlin';

        return null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Scope contacts visible to the given user (Admin sees all team leads or filtered by agent; Agent sees own + assigned).
     */
    public function scopeVisibleTo($query, User $user, ?int $filterAgentId = null)
    {
        if ($user->isAdmin()) {
            if ($filterAgentId) {
                return $query->where(function ($q) use ($filterAgentId) {
                    $q->where('assigned_to', $filterAgentId)
                        ->orWhere(function ($sub) use ($filterAgentId) {
                            $sub->whereNull('assigned_to')->where('user_id', $filterAgentId);
                        });
                });
            }
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('assigned_to', $user->id)
                ->orWhere(function ($sub) use ($user) {
                    $sub->whereNull('assigned_to')->where('user_id', $user->id);
                });
        });
    }

    public function isAccessibleBy(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($this->assigned_to !== null) {
            return (int) $this->assigned_to === (int) $user->id;
        }

        return (int) $this->user_id === (int) $user->id;
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class)->latest();
    }

    public function latestCallLog(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CallLog::class)->latestOfMany();
    }

    /**
     * Get the best phone number from direct column or custom variables.
     */
    public function getDisplayPhoneAttribute(): ?string
    {
        if (!empty($this->phone)) {
            return trim($this->phone);
        }

        $candidates = ['phone', 'phone_number', 'telephone', 'mobile', 'cell', 'clinic_phone'];
        foreach ($candidates as $key) {
            $val = $this->getCustomVariable([$key]);
            if (!empty($val)) {
                return trim($val);
            }
        }

        return null;
    }

    /**
     * Get clean E.164 formatted phone number for Twilio dialing (+1XXXXXXXXXX).
     */
    public function getE164PhoneAttribute(): ?string
    {
        $raw = $this->display_phone;
        if (empty($raw)) {
            return null;
        }

        $digits = preg_replace('/[^\d]/', '', $raw);
        if (strlen($digits) === 10) {
            return '+1' . $digits;
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+' . $digits;
        }
        if (str_starts_with($raw, '+')) {
            return '+' . $digits;
        }

        return $digits ? '+' . $digits : null;
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ContactList::class, 'contact_list_members');
    }

    public function contactLists(): BelongsToMany
    {
        return $this->lists();
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function websiteAudits(): HasMany
    {
        return $this->hasMany(WebsiteAudit::class)->latest('audited_at');
    }

    public function latestWebsiteAudit(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(WebsiteAudit::class)->latestOfMany('audited_at');
    }

    public function competitorAnalyses(): HasMany
    {
        return $this->hasMany(CompetitorAnalysis::class)->latest();
    }

    public function latestCompetitorAnalysis(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CompetitorAnalysis::class)->latestOfMany();
    }

    public function personalizationDrafts(): HasMany
    {
        return $this->hasMany(PersonalizationDraft::class);
    }

    public function getCustomVariable(array|string $keys, mixed $default = null): mixed
    {
        $vars = $this->custom_variables ?? [];
        $keyList = is_array($keys) ? $keys : [$keys];
        foreach ($keyList as $key) {
            $normKey = strtolower(trim((string) $key));
            if (isset($vars[$normKey]) && $vars[$normKey] !== '') {
                return $vars[$normKey];
            }
            $snakeKey = str_replace([' ', '-'], '_', $normKey);
            if (isset($vars[$snakeKey]) && $vars[$snakeKey] !== '') {
                return $vars[$snakeKey];
            }
        }
        return $default;
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function hasRealEmail(): bool
    {
        return !empty($this->email)
            && !str_ends_with(strtolower($this->email), '@coldlead.local')
            && filter_var($this->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Summary badge showing whether this contact is in any email campaign (replied / emailed / queued).
     */
    public function getEmailOutreachBadgeAttribute(): ?array
    {
        if (!$this->hasRealEmail()) {
            return null;
        }

        $recipients = $this->relationLoaded('campaignRecipients')
            ? $this->campaignRecipients
            : $this->campaignRecipients()->with('campaign')->get();

        if ($recipients->isEmpty()) {
            return null;
        }

        $replied = $recipients->firstWhere('status', 'replied');
        if ($replied) {
            $campName = $replied->campaign?->name ?? 'Email Campaign';
            return [
                'label' => '💬 Email Replied',
                'title' => "Replied in {$campName}",
                'class' => 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30',
            ];
        }

        $emailed = $recipients->first(fn ($r) => $r->last_sent_at !== null || (int) $r->current_step_number > 1);
        if ($emailed) {
            $campName = $emailed->campaign?->name ?? 'Email Campaign';
            $dateText = $emailed->last_sent_at ? ' • ' . $emailed->last_sent_at->format('M d') : '';
            return [
                'label' => '📧 Emailed' . $dateText,
                'title' => "Sent Step {$emailed->current_step_number} in {$campName}",
                'class' => 'bg-indigo-500/15 text-indigo-300 border border-indigo-500/30',
            ];
        }

        $queued = $recipients->first(fn ($r) => in_array($r->status, ['queued', 'in_progress'], true));
        if ($queued) {
            $campName = $queued->campaign?->name ?? 'Email Campaign';
            return [
                'label' => '⏳ Email Queued',
                'title' => "Queued in {$campName} (not sent yet)",
                'class' => 'bg-amber-500/15 text-amber-300 border border-amber-500/30',
            ];
        }

        return null;
    }

    /**
     * Find a contact by phone number ignoring formatting differences (+1 817-834-3666 vs +18178343666).
     */
    public static function findByPhoneNumber(?int $userId, ?string $phone): ?self
    {
        $digits = preg_replace('/[^\d]/', '', (string) $phone);
        if (strlen($digits) < 7) {
            return null;
        }

        $matchDigits = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        $query = static::query();
        if ($userId !== null) {
            $query->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)->orWhere('assigned_to', $userId);
            });
        }

        return $query->where(function ($q) use ($matchDigits) {
            $q->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE ?",
                ["%{$matchDigits}"]
            )->orWhere('custom_variables->phone', 'like', "%{$matchDigits}%");
        })->first();
    }
}
