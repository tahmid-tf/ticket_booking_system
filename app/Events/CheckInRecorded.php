<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A gate scan was stored. The organizer's live check-in dashboard reloads its counts.
 */
class CheckInRecorded implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public string $eventUlid) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("organizer.event.{$this->eventUlid}");
    }

    public function broadcastAs(): string
    {
        return 'check-in.recorded';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
