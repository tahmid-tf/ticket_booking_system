<?php

namespace App\Jobs;

use App\Models\Payment;
use App\Support\Payments\PaymentProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;

/**
 * Re-verify a payment with its gateway and apply the result. Safe to run any
 * number of times (PaymentProcessor::apply is idempotent), so webhooks and the
 * reconciler can both dispatch it and failures simply retry.
 */
#[Queue('payments')]
class ConfirmPayment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public Payment $payment) {}

    public function uniqueId(): string
    {
        return (string) $this->payment->id;
    }

    public function handle(PaymentProcessor $processor): void
    {
        $processor->confirm($this->payment);
    }
}
