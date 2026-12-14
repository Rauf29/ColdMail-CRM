<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
    ];

    public static array $sensitiveKeys = [
        'gemini_api_key',
        'groq_api_key',
        'deepseek_api_key',
        'openrouter_api_key',
        'twilio_auth_token',
        'twilio_api_key_secret',
        'telegram_bot_token',
    ];

    public static function isSensitiveKey(string $key): bool
    {
        return in_array($key, static::$sensitiveKeys, true);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        if (!$setting) {
            return $default;
        }

        $val = $setting->value;

        // Auto-decrypt sensitive or encrypted settings
        if ($val !== null && ($setting->type === 'encrypted' || static::isSensitiveKey($key))) {
            try {
                $val = Crypt::decryptString($val);
            } catch (\Throwable) {
                // If value was stored plaintext before encryption support, fallback to raw value
            }
        }

        return match ($setting->type) {
            'boolean' => filter_var($val, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $val,
            'json' => json_decode($val, true),
            default => $val,
        };
    }

    public static function set(string $key, mixed $value, string $type = 'string', ?string $description = null): self
    {
        $storedValue = match ($type) {
            'boolean' => $value ? '1' : '0',
            'json' => is_string($value) ? $value : json_encode($value),
            default => (string) $value,
        };

        // Auto-encrypt sensitive keys
        if ($storedValue !== '' && (static::isSensitiveKey($key) || $type === 'encrypted')) {
            try {
                $storedValue = Crypt::encryptString($storedValue);
                $type = 'encrypted';
            } catch (\Throwable) {
                // If app key is missing or encryption fails in tests, keep storedValue
            }
        }

        return static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $storedValue,
                'type' => $type,
                'description' => $description,
            ]
        );
    }

    public static function isKillSwitchActive(): bool
    {
        return (bool) static::get('kill_switch_active', false);
    }
}
