<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUlid;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * A registered gate device. Authenticates to the scanner API with its own
 * Sanctum token (it is authenticatable for that alone: no password or
 * session), so a lost phone can be revoked without touching user accounts.
 */
#[Fillable(['organization_id', 'user_id', 'name', 'platform', 'last_seen_at', 'last_synced_at', 'revoked_at'])]
class ScannerDevice extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens, HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ScanLog, $this>
     */
    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
