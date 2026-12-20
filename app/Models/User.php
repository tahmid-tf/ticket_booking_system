<?php

namespace App\Models;

use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Support\Admin\AdminMode;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Represent a personal or organization-managed login. Platform roles control admin
 * access, while team memberships determine permissions within each organization.
 */
#[Fillable(['name', 'email', 'phone', 'locale', 'password', 'current_organization_id'])]
#[Hidden(['password', 'scanner_password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser
{
    /** Platform staff roles allowed into the /admin panel. */
    public const ADMIN_ROLES = ['super_admin', 'admin', 'support', 'finance'];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'scanner_password' => 'encrypted',
            'frozen_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && $this->hasAnyRole(self::ADMIN_ROLES);
    }

    /**
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(OrganizationMember::class)
            ->withPivot('role', 'permissions')
            ->withTimestamps();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'current_organization_id');
    }

    /**
     * The organization that created this account, when it is a scanner or manager login.
     *
     * @return BelongsTo<Organization, $this>
     */
    public function managingOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'managed_by_organization_id');
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    /**
     * A scanner or manager login made by an organizer, not a person's own account.
     */
    public function isManagedAccount(): bool
    {
        return $this->managed_by_organization_id !== null;
    }

    /**
     * Events this user is assigned to scan at.
     *
     * @return BelongsToMany<Event, $this>
     */
    public function scannerEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_scanner')->withTimestamps();
    }

    /**
     * Scanner staff only work the events they are assigned to; managers scan
     * only when an owner lets them; owners and finance can check in at any of
     * the organization's events.
     */
    public function canScanAt(Event $event): bool
    {
        return match ($this->roleIn($event->organization)) {
            null => false,
            OrganizationRole::Scanner => $this->scannerEvents()->whereKey($event->id)->exists(),
            OrganizationRole::Manager => $this->hasOrganizationPermission($event->organization, ManagerPermission::CheckIn),
            default => true,
        };
    }

    /**
     * Owners hold every permission; managers hold the ones an owner granted them.
     * Finance and scanner staff hold none.
     */
    public function hasOrganizationPermission(Organization $organization, ManagerPermission $permission): bool
    {
        return in_array($permission, $this->organizationPermissions($organization), true);
    }

    /**
     * Owners have every manager permission. For managers, skip stored values that no longer
     * match a permission the application recognizes.
     *
     * @return list<ManagerPermission>
     */
    public function organizationPermissions(Organization $organization): array
    {
        $member = $this->organizations->firstWhere('id', $organization->id)?->pivot;

        return match ($this->roleIn($organization)) {
            OrganizationRole::Owner => ManagerPermission::cases(),
            OrganizationRole::Manager => array_values(array_filter(array_map(
                fn ($value) => is_string($value) ? ManagerPermission::tryFrom($value) : null,
                $member->permissions ?? [],
            ))),
            default => [],
        };
    }

    /**
     * This user's role in the organization. A platform admin working inside it
     * (admin mode) counts as an owner.
     */
    public function roleIn(Organization $organization): ?OrganizationRole
    {
        if (app(AdminMode::class)->actsOn($this, $organization)) {
            return OrganizationRole::Owner;
        }

        $member = $this->organizations->firstWhere('id', $organization->id)?->pivot;

        return $member?->role;
    }

    public function belongsToOrganization(Organization $organization): bool
    {
        return $this->roleIn($organization) !== null;
    }

    /**
     * @param  list<OrganizationRole>  $roles
     */
    public function hasOrganizationRole(Organization $organization, array $roles): bool
    {
        return in_array($this->roleIn($organization), $roles, true);
    }

    /**
     * The organization the organizer area works on: the selected one if the user
     * still belongs to it, otherwise their first membership.
     */
    public function resolveCurrentOrganization(): ?Organization
    {
        if ($adminOrganization = app(AdminMode::class)->organization($this)) {
            return $adminOrganization;
        }

        $current = $this->organizations->firstWhere('id', $this->current_organization_id)
            ?? $this->organizations->first();

        if ($current && $current->id !== $this->current_organization_id) {
            $this->forceFill(['current_organization_id' => $current->id])->save();
        }

        return $current;
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone !== null && $this->phone_verified_at !== null;
    }

    /**
     * Record that the user controls this number. Papers uploaded at organizer
     * sign-up go to review only now, so unconfirmed sign-ups never reach staff.
     */
    public function markPhoneVerified(): void
    {
        $this->forceFill(['phone_verified_at' => now()])->save();

        $this->organizations()
            ->wherePivot('role', OrganizationRole::Owner)
            ->whereNull('kyc_submitted_at')
            ->get()
            ->filter(fn (Organization $organization) => $organization->hasMedia('kyc_trade_licence') && $organization->hasMedia('kyc_owner_nid'))
            ->each(fn (Organization $organization) => $organization->submitKyc($this));
    }

    /**
     * Wait for the first successful authenticator confirmation. Generating a setup secret
     * alone leaves two-factor sign-in disabled.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * Organizers this user follows.
     *
     * @return BelongsToMany<Organization, $this>
     */
    public function followedOrganizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_follows')->withTimestamps();
    }
}
