<?php

namespace App\Support\Payments;

/**
 * A payment gateway (bKash, EPS, Stripe, sandbox). Drivers only talk to the
 * gateway; callers decide what a verified payment means for their records.
 */
interface GatewayDriver
{
    /**
     * Start a hosted checkout. The buyer is sent to the returned URL and comes
     * back to the request's return URL with the gateway reference.
     */
    public function checkout(CheckoutRequest $request): CheckoutSession;

    /**
     * Ask the gateway, server to server, what happened to a checkout.
     * Never trust the browser's return parameters alone.
     */
    public function verify(string $gatewayReference): PaymentResult;
}
