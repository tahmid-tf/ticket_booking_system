<?php

namespace App\Console\Commands;

use App\Support\Access\WaitingRoom;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Remove waiting room entries after their events start. Admission during sales is
 * calculated when buyers check their place.
 */
#[Signature('waiting-rooms:prune')]
#[Description('Delete waiting room places for events that have started')]
class PruneWaitingRooms extends Command
{
    public function handle(WaitingRoom $room): int
    {
        $this->info("Removed {$room->prune()} waiting room places.");

        return self::SUCCESS;
    }
}
