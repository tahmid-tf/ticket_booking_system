<?php

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Define an event discount, its validity period and usage limit. Checkout applies the
 * discount to each eligible ticket before calculating fees.
 */
#[Fillable(['event_id', 'code', 'discount_type', 'discount_value', 'max_uses', 'uses', 'ticket_type_ids', 'starts_at', 'ends_at', 'is_active'])]
class PromoCode extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'integer',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'ticket_type_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Discount in paisa on one ticket of the given face value.
     */
    public function discountFor(int $price): int
    {
        $discount = $this->discount_type === DiscountType::Percent
            ? intdiv($price * $this->discount_value + 5000, 10000)
            : $this->discount_value;

        return min($price, $discount);
    }

    /**
     * Check the code's active dates and usage limit. OrderPricer separately checks which
     * ticket types qualify for the discount.
     */
    public function isUsable(): bool
    {
        return $this->is_active
            && ($this->max_uses === null || $this->uses < $this->max_uses)
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
