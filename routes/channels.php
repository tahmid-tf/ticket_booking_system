<?php

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
| Public channel "event.{ulid}.seats" needs no rule: it only says that seats changed.
*/

Broadcast::channel('organizer.event.{ulid}', function (User $user, string $ulid) {
    $event = Event::where('ulid', $ulid)->with('organization')->first();

    return $event !== null && $user->can('scanTickets', $event->organization);
});
