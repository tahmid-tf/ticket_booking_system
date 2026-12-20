<?php

namespace App\Console\Commands;

use App\Support\Checkout\Inventory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Return expired reservations to inventory even when nobody opens another checkout for
 * the event.
 */
#[Signature('holds:release')]
#[Description('Release tickets and seats held by checkouts that ran out of time')]
class ReleaseExpiredHolds extends Command
{
    public function handle(Inventory $inventory): int
    {
        $this->info("Released {$inventory->releaseExpired()} expired checkouts.");

        return self::SUCCESS;
    }
}
