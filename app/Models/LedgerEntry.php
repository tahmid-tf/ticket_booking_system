<?php

namespace App\Models;

use App\Enums\LedgerEntryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Keep a permanent history of the organizer's balance. Credits are positive and debits are
 * negative. Record corrections as new entries.
 */
#[Fillable(['organization_id', 'event_id', 'order_id', 'refund_id', 'payout_id', 'settlement_id', 'type', 'amount', 'balance_after', 'description'])]
class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ledger entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Ledger entries are immutable.'));
    }

    /**
     * Append an entry. Locks the organization row so concurrent writers are
     * serialized and cannot compute the same running balance (this works even
     * before the organization has any ledger rows).
     *
     * @param  array<string, mixed>  $attributes  References such as event_id, order_id, description
     */
    public static function record(Organization $organization, LedgerEntryType $type, int $amount, array $attributes = []): self
    {
        return DB::transaction(function () use ($organization, $type, $amount, $attributes) {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->first();

            $previous = self::query()
                ->where('organization_id', $organization->id)
                ->latest('id')
                ->value('balance_after') ?? 0;

            return self::create([
                ...$attributes,
                'organization_id' => $organization->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $previous + $amount,
            ]);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount' => 'integer',
            'balance_after' => 'integer',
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
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
