<?php

namespace App\Support\Payments;

final readonly class CheckoutSession
{
    public function __construct(
        public string $gatewayReference,
        public string $redirectUrl,
    ) {}
}
