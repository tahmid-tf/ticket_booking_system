<?php

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money in paisa, rates in basis points.
 */
#[Fillable(['slug', 'name', 'description', 'monthly_price', 'per_event_price', 'commission_bps', 'per_ticket_fixed', 'per_ticket_cap', 'payout_delay_days', 'features', 'is_public', 'is_active', 'sort_order'])]
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_price' => 'integer',
            'per_event_price' => 'integer',
            'commission_bps' => 'integer',
            'per_ticket_fixed' => 'integer',
            'per_ticket_cap' => 'integer',
            'features' => 'array',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<PlanCommissionTier, $this>
     */
    public function commissionTiers(): HasMany
    {
        return $this->hasMany(PlanCommissionTier::class)->orderBy('min_attendees');
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Commission rate for an expected audience size; falls back to the base rate.
     */
    public function commissionBpsFor(int $attendees): int
    {
        $tier = $this->commissionTiers->first(
            fn (PlanCommissionTier $tier) => $attendees >= $tier->min_attendees
                && ($tier->max_attendees === null || $attendees <= $tier->max_attendees),
        );

        return $tier?->commission_bps ?? $this->commission_bps;
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) ($this->features[$feature] ?? false);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('is_active', true)->where('is_public', true)->orderBy('sort_order');
    }
}
