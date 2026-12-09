<?php

namespace App\Support\Payments;

/**
 * A verified webhook telling us a checkout changed. The notice only says which
 * checkout to look at; the payment is always re-verified with the gateway.
 */
final readonly class WebhookNotice
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public ?string $gatewayReference,
        public array $payload = [],
    ) {}
}
