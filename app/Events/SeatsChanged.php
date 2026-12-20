<?php

namespace App\Events;

use App\Models\Event;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ask open seat maps to refresh availability after a hold, release or refund. The public
 * event carries no seat or buyer details.
 */
class SeatsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public string $eventUlid) {}

    public static function for(Event $event): void
    {
        if ($event->seat_map_id !== null) {
            self::dispatch($event->ulid);
        }
    }

    public function broadcastOn(): Channel
    {
        return new Channel("event.{$this->eventUlid}.seats");
    }

    public function broadcastAs(): string
    {
        return 'seats.changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
