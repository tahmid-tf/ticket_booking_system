<?php

namespace App\Support\Payments;

/**
 * Amount in paisa (BDT).
 */
final readonly class CheckoutRequest
{
    public function __construct(
        public string $reference,
        public int $amount,
        public string $description,
        public string $returnUrl,
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $customerEmail = null,
    ) {}
}
