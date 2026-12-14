<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorAnalysis extends Model
{
    use HasFactory;

    protected $fillable = [
        'contact_id',
        'keyword',
        'location',
        'competitor_name',
        'rating',
        'review_count',
        'rank',
        'maps_url',
        'website_url',
        'relevance_score',
        'confidence_flag',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'float',
            'review_count' => 'integer',
            'relevance_score' => 'float',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
