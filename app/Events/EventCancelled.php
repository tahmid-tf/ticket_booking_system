<?php

namespace App\Events;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An organizer or admin cancelled an event. Refunds and buyer notices
 * listen for this (Phase 7).
 */
class EventCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(public Event $event, public ?User $cancelledBy) {}
}
