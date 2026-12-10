<?php

namespace App\Console\Commands;

use App\Support\Payouts\PayoutLedger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('settlements:create')]
#[Description('Settle events whose payout delay has passed and queue their payouts for approval')]
class CreateSettlements extends Command
{
    public function handle(PayoutLedger $ledger): int
    {
        $created = $ledger->eventsDueForSettlement()->map(fn ($event) => $ledger->settle($event))->filter()->count();

        $this->info("Created {$created} settlements.");

        return self::SUCCESS;
    }
}
