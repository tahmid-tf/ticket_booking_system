<?php

namespace App\Models;

use App\Enums\DeletionRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Track a manager's request to delete a ticket and the reviewer's decision.
 */
#[Fillable([
    'organization_id', 'order_id', 'ticket_id', 'requested_by_id', 'requested_by_name', 'reason', 'status',
    'decided_by_id', 'decided_by_name', 'decision_note', 'decided_at', 'ticket_deletion_id',
])]
class TicketDeletionRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => DeletionRequestStatus::class,
            'decided_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', DeletionRequestStatus::Pending);
    }

    public function isPending(): bool
    {
        return $this->status === DeletionRequestStatus::Pending;
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * The ticket, even after it was deleted.
     *
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class)->withTrashed();
    }
}
