<?php

namespace App\Console\Commands;

use App\Enums\PaymentGateway;
use App\Support\Payments\BkashGateway;
use App\Support\Payments\PaymentManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Asks bKash for a token with the configured credentials. No payment is
 * created and no money moves.
 */
#[Signature('bkash:check')]
#[Description('Check the configured bKash credentials by requesting a token')]
class CheckBkashCredentials extends Command
{
    public function handle(PaymentManager $payments): int
    {
        $gateway = $payments->gateway(PaymentGateway::Bkash);

        if (! $gateway instanceof BkashGateway) {
            $this->error('bKash is using the local sandbox. Set PAYMENTS_BKASH_DRIVER=bkash first.');

            return self::FAILURE;
        }

        $this->line('Checking credentials against '.config('services.bkash.base_url').' …');

        try {
            $gateway->checkCredentials();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('bKash accepted the credentials.');

        return self::SUCCESS;
    }
}
