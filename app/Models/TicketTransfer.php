<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link the original ticket to its replacement after a transfer. The recipient receives a
 * new code for the same order and seat.
 */
#[Fillable(['from_ticket_id', 'to_ticket_id', 'from_user_id', 'to_name', 'to_phone', 'to_email'])]
class TicketTransfer extends Model
{
    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function fromTicket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'from_ticket_id');
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function toTicket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'to_ticket_id');
    }
}
