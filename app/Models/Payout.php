<?php

namespace App\Models;

use App\Enums\PayoutStatus;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Money for one event: requested by the organizer once it has ended, or sent
 * by an admin without a request. An admin pays it with a transaction copy or
 * rejects it with remarks.
 *
 * A cancellation asks to call the event off as well. Its request_note is the
 * reason buyers see, and paying it cancels the event.
 */
#[Fillable(['organization_id', 'event_id', 'is_cancellation', 'settlement_id', 'payout_account_id', 'requested_by', 'processed_by', 'amount', 'status', 'request_note', 'remarks', 'reference', 'failure_reason', 'paid_at', 'rejected_at'])]
class Payout extends Model implements HasMedia
{
    use HasPublicUlid, InteractsWithMedia;

    /** The bank slip or wallet receipt that proves the transfer. */
    public const PROOF = 'proof';

    public const PROOF_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PayoutStatus::class,
            'amount' => 'integer',
            'is_cancellation' => 'boolean',
            'paid_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * Pending and processing requests both count as open while finance finishes the payout.
     */
    public function isOpen(): bool
    {
        return in_array($this->status, [PayoutStatus::Pending, PayoutStatus::Processing], true);
    }

    /**
     * @param  Builder<Payout>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('payouts.status', [PayoutStatus::Pending, PayoutStatus::Processing]);
    }

    /**
     * Transaction copies show bank details, so they stay on the private disk.
     */
    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PROOF)
            ->singleFile()
            ->useDisk('local')
            ->acceptsMimeTypes(self::PROOF_TYPES);
    }

    public function proof(): ?Media
    {
        return $this->getFirstMedia(self::PROOF);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Settlement, $this>
     */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    /**
     * @return BelongsTo<PayoutAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class, 'payout_account_id')->withTrashed();
    }
}
