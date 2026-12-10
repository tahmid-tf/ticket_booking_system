<?php

namespace App\Models;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\HasPublicUlid;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['slug', 'name', 'legal_name', 'bio', 'email', 'phone', 'website', 'trade_licence', 'tin', 'bin', 'kyc_status', 'kyc_submitted_at', 'kyc_notes', 'verified_at'])]
class Organization extends Model implements HasMedia
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory, HasPublicUlid, InteractsWithMedia, SoftDeletes;

    /** Documents an organizer uploads for KYC review. */
    public const KYC_DOCUMENTS = ['trade_licence', 'owner_nid', 'tin_certificate'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trade_licence' => 'encrypted',
            'tin' => 'encrypted',
            'bin' => 'encrypted',
            'kyc_status' => KycStatus::class,
            'kyc_submitted_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('logo')
            ->singleFile()
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        // KYC files stay on the private disk; admins download them through an authorized route.
        foreach (self::KYC_DOCUMENTS as $document) {
            $this->addMediaCollection("kyc_{$document}")
                ->singleFile()
                ->useDisk('local')
                ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf']);
        }
    }

    /**
     * The first owner, for staff who need to act on the organization's behalf.
     */
    public function owner(): ?User
    {
        return $this->members()->wherePivot('role', OrganizationRole::Owner)->oldest('organization_user.created_at')->first();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationMember::class)
            ->withPivot('role')
            ->withTimestamps();
    }

    /**
     * @return HasMany<ScannerDevice, $this>
     */
    public function scannerDevices(): HasMany
    {
        return $this->hasMany(ScannerDevice::class);
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<PayoutAccount, $this>
     */
    public function payoutAccounts(): HasMany
    {
        return $this->hasMany(PayoutAccount::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Buyers following this organizer.
     *
     * @return BelongsToMany<User, $this>
     */
    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'organization_follows')->withTimestamps();
    }

    /**
     * Venues this organizer added (shared venues have no organization).
     *
     * @return HasMany<Venue, $this>
     */
    public function venues(): HasMany
    {
        return $this->hasMany(Venue::class);
    }

    /**
     * @return HasMany<SubscriptionInvoice, $this>
     */
    public function subscriptionInvoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(
            ['current_period_start' => 'max', 'id' => 'max'],
            fn ($query) => $query->where('status', SubscriptionStatus::Active),
        );
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    /**
     * @return HasMany<Settlement, $this>
     */
    public function settlements(): HasMany
    {
        return $this->hasMany(Settlement::class);
    }

    /**
     * @return HasMany<Payout, $this>
     */
    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    /**
     * @return HasMany<OrganizationInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    public function isVerified(): bool
    {
        return $this->kyc_status === KycStatus::Verified;
    }

    public function approveKyc(User $reviewer): void
    {
        $this->update(['kyc_status' => KycStatus::Verified, 'verified_at' => now(), 'kyc_notes' => null]);

        activity('kyc')->causedBy($reviewer)->performedOn($this)->log('kyc_approved');
    }

    /**
     * The reason is shown to the organizer so they can fix and resubmit.
     */
    public function rejectKyc(User $reviewer, string $reason): void
    {
        $this->update(['kyc_status' => KycStatus::Rejected, 'verified_at' => null, 'kyc_notes' => $reason]);

        activity('kyc')->causedBy($reviewer)->performedOn($this)->withProperties(['reason' => $reason])->log('kyc_rejected');
    }

    public function hasSubmittedKyc(): bool
    {
        return $this->kyc_submitted_at !== null;
    }

    /**
     * Plan in force: the active subscription's plan, or Starter until a paid plan is active.
     */
    public function currentPlan(): ?Plan
    {
        return $this->activeSubscription?->plan ?? Plan::where('slug', 'starter')->first();
    }

    /**
     * Onboarding steps in order, with whether each is done.
     *
     * @return array{organization: bool, verification: bool, payout: bool, plan: bool}
     */
    public function onboardingProgress(): array
    {
        return [
            'organization' => true,
            'verification' => $this->hasSubmittedKyc(),
            'payout' => $this->payoutAccounts()->exists(),
            'plan' => $this->subscriptions()->exists(),
        ];
    }

    public function hasCompletedOnboarding(): bool
    {
        return ! in_array(false, $this->onboardingProgress(), true);
    }

    public function logoUrl(): ?string
    {
        return $this->getFirstMediaUrl('logo') ?: null;
    }

    /**
     * Current ledger balance in paisa (latest running balance).
     */
    public function balance(): int
    {
        return (int) ($this->ledgerEntries()->latest('id')->value('balance_after') ?? 0);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function verified(Builder $query): void
    {
        $query->where('kyc_status', KycStatus::Verified);
    }
}
