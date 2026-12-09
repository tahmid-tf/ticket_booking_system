<?php

namespace App\Support\Payments;

use App\Enums\RefundStatus;

/**
 * What the gateway said about a refund. Pending means it must be finished by
 * hand (or the gateway confirms later). Amount in paisa.
 */
final readonly class RefundResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public RefundStatus $status,
        public ?string $gatewayRefundId = null,
        public array $payload = [],
    ) {}
}
