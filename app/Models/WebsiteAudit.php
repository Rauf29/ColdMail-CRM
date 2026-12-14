<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteAudit extends Model
{
    use HasFactory;

    protected $fillable = [
        'contact_id',
        'url',
        'load_time_seconds',
        'load_speed_grade',
        'missing_meta_desc',
        'missing_h1',
        'mobile_viewport',
        'has_ssl',
        'cms',
        'confidence_score',
        'title_tag',
        'audit_summary',
        'raw_checks',
        'audited_at',
    ];

    protected function casts(): array
    {
        return [
            'load_time_seconds' => 'float',
            'missing_meta_desc' => 'boolean',
            'missing_h1' => 'boolean',
            'mobile_viewport' => 'boolean',
            'has_ssl' => 'boolean',
            'confidence_score' => 'integer',
            'raw_checks' => 'array',
            'audited_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function isFresh(int $days = 14): bool
    {
        return $this->audited_at && $this->audited_at->gt(now()->subDays($days));
    }
}
