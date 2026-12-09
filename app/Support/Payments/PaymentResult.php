<?php

namespace App\Support\Payments;

use App\Enums\PaymentStatus;

/**
 * A verified gateway answer. Amount in paisa.
 */
final readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $payload  raw verified response, kept for audits
     */
    public function __construct(
        public PaymentStatus $status,
        public string $gatewayReference,
        public int $amount,
        public ?string $transactionId = null,
        public ?string $method = null,
        public array $payload = [],
    ) {}

    public function succeeded(): bool
    {
        return $this->status === PaymentStatus::Succeeded;
    }
}
