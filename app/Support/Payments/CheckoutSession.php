<?php

namespace App\Support\Payments;

/**
 * Keep the gateway reference for later verification and send the buyer to the checkout
 * URL supplied by the gateway.
 */
final readonly class CheckoutSession
{
    public function __construct(
        public string $gatewayReference,
        public string $redirectUrl,
    ) {}
}
