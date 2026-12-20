<?php

namespace App\Jobs;

use App\Models\Payment;
use App\Support\Payments\PaymentProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;

/**
 * Ask the gateway for the payment status and apply it to the order. Webhooks and
 * reconciliation can both queue this job because PaymentProcessor handles repeat
 * confirmations.
 */
#[Queue('payments')]
class ConfirmPayment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public Payment $payment) {}

    /**
     * Deduplicate queued confirmations by payment attempt. Two attempts on the same order
     * may each need a separate gateway check.
     */
    public function uniqueId(): string
    {
        return (string) $this->payment->id;
    }

    public function handle(PaymentProcessor $processor): void
    {
        $processor->confirm($this->payment);
    }
}
