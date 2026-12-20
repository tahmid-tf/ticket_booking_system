<?php

namespace App\Models;

use App\Casts\EncryptedOrEmpty;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Group an organizer's events, team and billing settings. A person's role and permissions
 * depend on their membership in this organization.
 */
#[Fillable(['slug', 'name', 'legal_name', 'bio', 'email', 'phone', 'website', 'trade_licence', 'tin', 'bin', 'kyc_status', 'kyc_submitted_at', 'kyc_notes', 'verified_at', 'service_charge', 'gateway_fee_bps'])]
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
            'trade_licence' => EncryptedOrEmpty::class,
            'tin' => EncryptedOrEmpty::class,
            'bin' => EncryptedOrEmpty::class,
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
     * Service charge per paid ticket, in paisa: this organization's own, or the platform default.
     */
    public function serviceCharge(): int
    {
        return $this->service_charge ?? (int) config('fees.service_charge');
    }

    /**
     * Gateway fee on the ticket price, in basis points: this organization's own, or the platform default.
     */
    public function gatewayFeeBps(): int
    {
        return $this->gateway_fee_bps ?? (int) config('fees.gateway_fee_bps');
    }

    public function hasCustomFees(): bool
    {
        return $this->service_charge !== null || $this->gateway_fee_bps !== null;
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(OrganizationMember::class)
            ->withPivot('role', 'permissions')
            ->withTimestamps();
    }

    /**
     * Every login this organization created and manages: scanner and manager accounts.
     *
     * @return HasMany<User, $this>
     */
    public function staffAccounts(): HasMany
    {
        return $this->hasMany(User::class, 'managed_by_organization_id');
    }

    /**
     * Shared scanner logins this organization created and manages.
     *
     * @return HasMany<User, $this>
     */
    public function scannerAccounts(): HasMany
    {
        return $this->staffAccounts()->whereHas('organizations', fn ($query) => $query->where('organization_user.role', OrganizationRole::Scanner->value));
    }

    /**
     * Manager logins this organization created and manages.
     *
     * @return HasMany<User, $this>
     */
    public function managerAccounts(): HasMany
    {
        return $this->staffAccounts()->whereHas('organizations', fn ($query) => $query->where('organization_user.role', OrganizationRole::Manager->value));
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
     * Where payouts are sent.
     */
    public function defaultPayoutAccount(): ?PayoutAccount
    {
        return $this->payoutAccounts()->where('is_default', true)->latest('id')->first();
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
     * Select the active period with the latest start date. When dates match, the higher
     * subscription ID breaks the tie.
     *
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

    /**
     * Make the creator the first owner and select the new organization immediately. Clear
     * cached memberships so access checks see the new role.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createOwnedBy(User $owner, array $attributes): self
    {
        $organization = self::create($attributes);
        $organization->members()->attach($owner, ['role' => OrganizationRole::Owner]);
        $owner->forceFill(['current_organization_id' => $organization->id])->save();
        $owner->unsetRelation('organizations');

        activity('organizer')->causedBy($owner)->performedOn($organization)->log('organization_created');

        return $organization;
    }

    /**
     * Page address from the name: "nightjar-live", with a random ending when that is taken or too short.
     */
    public static function uniqueSlug(string $name): string
    {
        $slug = rtrim(Str::limit(Str::slug($name), 50, ''), '-');

        if (strlen($slug) >= 3 && self::withTrashed()->where('slug', $slug)->doesntExist()) {
            return $slug;
        }

        return ($slug ?: 'organizer').'-'.Str::lower(Str::random(5));
    }

    public function isVerified(): bool
    {
        return $this->kyc_status === KycStatus::Verified;
    }

    /**
     * Business details as shown to the organizer, with the names of the files on record.
     *
     * @return array{legal_name: string|null, trade_licence: string|null, tin: string|null, bin: string|null, status: string, notes: string|null, documents: array<string, string|null>}
     */
    public function kycDetails(): array
    {
        return [
            ...$this->only('legal_name', 'trade_licence', 'tin', 'bin'),
            'status' => $this->kyc_status->value,
            'notes' => $this->kyc_status === KycStatus::Rejected ? $this->kyc_notes : null,
            'documents' => collect(self::KYC_DOCUMENTS)
                ->mapWithKeys(fn (string $document) => [$document => $this->getFirstMedia("kyc_{$document}")?->file_name])
                ->all(),
        ];
    }

    /**
     * Store business details and any newly uploaded documents ("{document}_file"), without sending them to review.
     *
     * @param  array<string, mixed>  $validated
     */
    public function saveKycDetails(array $validated): void
    {
        $this->update(Arr::only($validated, ['legal_name', 'trade_licence', 'tin', 'bin']));

        foreach (self::KYC_DOCUMENTS as $document) {
            if (isset($validated["{$document}_file"])) {
                $this->addMedia($validated["{$document}_file"])->toMediaCollection("kyc_{$document}");
            }
        }
    }

    /**
     * Send the papers to review. Resubmitting after a rejection puts the organization back in the queue.
     */
    public function submitKyc(User $submitter): void
    {
        $this->update([
            'kyc_status' => $this->isVerified() ? KycStatus::Verified : KycStatus::Pending,
            'kyc_submitted_at' => now(),
        ]);

        activity('organizer')->causedBy($submitter)->performedOn($this)->log('kyc_submitted');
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
     * Submitting documents completes onboarding. Approval is a separate step checked by
     * isVerified().
     */
    public function hasCompletedOnboarding(): bool
    {
        return $this->hasSubmittedKyc();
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
