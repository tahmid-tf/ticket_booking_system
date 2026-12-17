<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Why and by whom a ticket was deleted. Written once and never changed: the
 * model refuses updates and deletes, and so does the database.
 */
#[Fillable([
    'organization_id', 'event_id', 'order_id', 'ticket_id', 'deleted_by_id', 'deleted_by_name', 'event_title',
    'order_reference', 'ticket_number', 'ticket_type', 'seat', 'holder_name', 'holder_phone', 'holder_email', 'reason',
])]
class TicketDeletion extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ticket deletion records cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Ticket deletion records cannot be deleted.'));
    }

    /**
     * @return HasOne<TicketRestoration, $this>
     */
    public function restoration(): HasOne
    {
        return $this->hasOne(TicketRestoration::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
