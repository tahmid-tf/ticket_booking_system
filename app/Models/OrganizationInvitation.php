<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A pending team invite. Only the SHA-256 of the link token is stored, so a
 * database leak does not expose working invite links.
 */
#[Fillable(['organization_id', 'invited_by', 'email', 'phone', 'role', 'token', 'expires_at', 'accepted_at'])]
#[Hidden(['token'])]
class OrganizationInvitation extends Model
{
    public const VALID_DAYS = 7;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * Create an invite and return it with the plain token for the link.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(Organization $organization, User $inviter, OrganizationRole $role, ?string $email, ?string $phone): array
    {
        $token = Str::random(48);

        $invitation = self::create([
            'organization_id' => $organization->id,
            'invited_by' => $inviter->id,
            'email' => $email,
            'phone' => $phone,
            'role' => $role,
            'token' => self::hashToken($token),
            'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);

        return [$invitation, $token];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Hash the token from the invitation link and match it only against unexpired
     * invitations that nobody has accepted.
     */
    public static function findPendingByToken(string $token): ?self
    {
        return self::query()->pending()->where('token', self::hashToken($token))->first();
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
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * Whether the invite was addressed to this user's email or phone.
     */
    public function isAddressedTo(User $user): bool
    {
        return ($this->email !== null && $user->email !== null && strcasecmp($this->email, $user->email) === 0)
            || ($this->phone !== null && $this->phone === $user->phone);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }
}
