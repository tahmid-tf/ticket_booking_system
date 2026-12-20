<?php

namespace App\Events;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Trigger platform refunds and release open holds after a direct cancellation. Cancellations
 * settled through an organizer payout follow a separate process.
 */
class EventCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(public Event $event, public ?User $cancelledBy) {}
}
