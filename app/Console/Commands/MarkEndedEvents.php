<?php

namespace App\Console\Commands;

use App\Support\Events\EventPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('events:mark-ended')]
#[Description('Mark published events that have finished as ended')]
class MarkEndedEvents extends Command
{
    public function handle(EventPublisher $publisher): int
    {
        $this->info("Marked {$publisher->markEnded()} event(s) as ended.");

        return self::SUCCESS;
    }
}
