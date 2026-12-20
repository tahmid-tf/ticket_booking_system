<?php

namespace App\Models;

use App\Support\Discovery\EventCatalog;
use Database\Factories\TicketTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Set the price and capacity for one kind of ticket. Both sold tickets and temporary
 * checkout holds reduce the quantity still available.
 */
#[Fillable([
    'event_id', 'event_session_id', 'name', 'description', 'price', 'quantity', 'quantity_sold', 'quantity_held',
    'min_per_order', 'max_per_order', 'sales_start_at', 'sales_end_at', 'is_seated', 'price_zone', 'is_hidden', 'sort_order',
])]
class TicketType extends Model
{
    /** @use HasFactory<TicketTypeFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(fn () => EventCatalog::flush());
        static::deleted(fn () => EventCatalog::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'quantity' => 'integer',
            'quantity_sold' => 'integer',
            'quantity_held' => 'integer',
            'min_per_order' => 'integer',
            'max_per_order' => 'integer',
            'is_seated' => 'boolean',
            'is_hidden' => 'boolean',
            'sales_start_at' => 'datetime',
            'sales_end_at' => 'datetime',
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
     * @return BelongsTo<EventSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(EventSession::class, 'event_session_id');
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Types buyers may see. A type with no seats, such as VIP at an event that has
     * no VIP area, is left out instead of showing as sold out.
     *
     * @param  Builder<TicketType>  $query
     */
    #[Scope]
    protected function offered(Builder $query): void
    {
        $query->where('is_hidden', false)->where('quantity', '>', 0);
    }

    /**
     * Subtract pending holds as well as completed sales so another buyer cannot reserve
     * tickets already in checkout.
     */
    public function remaining(): int
    {
        return max(0, $this->quantity - $this->quantity_sold - $this->quantity_held);
    }

    public function isSoldOut(): bool
    {
        return $this->remaining() === 0;
    }

    public function isFree(): bool
    {
        return $this->price === 0;
    }
}
