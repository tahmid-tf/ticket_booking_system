<?php

namespace App\Console\Commands;

use App\Support\Billing\SubscriptionBilling;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:renew-subscriptions')]
#[Description('Start the next period for subscriptions that ended, apply scheduled plan changes and flag unpaid ones')]
class RenewSubscriptions extends Command
{
    public function handle(SubscriptionBilling $billing): int
    {
        $result = $billing->renewDue();

        $this->info("Renewed {$result['renewed']} subscription(s); {$result['past_due']} now past due.");

        return self::SUCCESS;
    }
}
