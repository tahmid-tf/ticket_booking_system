<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Who brought a deleted ticket back, and why. Written once and never changed:
 * the model refuses updates and deletes, and so does the database.
 */
#[Fillable(['organization_id', 'ticket_deletion_id', 'ticket_id', 'restored_by_id', 'restored_by_name', 'reason'])]
class TicketRestoration extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ticket restoration records cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Ticket restoration records cannot be deleted.'));
    }

    /**
     * @return BelongsTo<TicketDeletion, $this>
     */
    public function deletion(): BelongsTo
    {
        return $this->belongsTo(TicketDeletion::class, 'ticket_deletion_id');
    }
}
