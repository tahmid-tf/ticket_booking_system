<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Jobs\ConfirmPayment;
use App\Models\Payment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Recheck unfinished payments when a buyer closes the tab or loses signal. bKash and EPS can
 * complete a payment without sending a webhook.
 */
#[Signature('payments:reconcile')]
#[Description('Re-check unfinished payments with their gateways')]
class ReconcilePayments extends Command
{
    public function handle(): int
    {
        $count = 0;

        Payment::where('status', PaymentStatus::Initiated)
            ->whereNotNull('gateway_payment_id')
            ->whereBetween('created_at', [now()->subDay(), now()->subMinutes(2)])
            ->each(function (Payment $payment) use (&$count) {
                ConfirmPayment::dispatch($payment);
                $count++;
            });

        $this->info("Queued {$count} payments for reconciliation.");

        return self::SUCCESS;
    }
}
