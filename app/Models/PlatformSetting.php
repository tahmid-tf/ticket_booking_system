<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A platform-wide setting changed from the admin panel, e.g. whether admin
 * staff must use two-factor sign-in. Read through value(), which caches.
 */
#[Fillable(['key', 'value'])]
class PlatformSetting extends Model
{
    public const ADMIN_TWO_FACTOR_REQUIRED = 'admin_two_factor_required';

    /** Whether VAT is charged on our fees. The rates themselves are tax rules. */
    public const VAT_ENABLED = 'vat_enabled';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function value(string $key, mixed $default = null): mixed
    {
        $stored = Cache::rememberForever(self::cacheKey($key), fn () => self::query()->find($key)?->value);

        return $stored ?? $default;
    }

    /**
     * Invalidate the cached setting after writing it. Reads cache the value indefinitely
     * until this key is cleared.
     */
    public static function put(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::cacheKey($key));
    }

    public static function adminTwoFactorRequired(): bool
    {
        return (bool) self::value(self::ADMIN_TWO_FACTOR_REQUIRED, true);
    }

    public static function vatEnabled(): bool
    {
        return (bool) self::value(self::VAT_ENABLED, true);
    }

    private static function cacheKey(string $key): string
    {
        return "platform_setting.{$key}";
    }
}
