<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suppression extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'email_normalized',
        'reason',
        'source',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function isSuppressed(int $userId, string $email): bool
    {
        $normalized = strtolower(trim($email));
        return static::where('user_id', $userId)
            ->where('email_normalized', $normalized)
            ->exists();
    }

    public static function suppress(int $userId, string $email, string $reason, ?string $source = null): self
    {
        $normalized = strtolower(trim($email));
        return static::updateOrCreate(
            ['user_id' => $userId, 'email_normalized' => $normalized],
            ['reason' => $reason, 'source' => $source]
        );
    }
}
