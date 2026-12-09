<?php

namespace App\Support\Payments;

use App\Enums\PaymentGateway;
use Illuminate\Support\Manager;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves the driver for each gateway from services.payments.drivers.
 * Real bKash, EPS and Stripe drivers arrive in Phase 7; until then every
 * gateway uses the sandbox outside production.
 */
class PaymentManager extends Manager
{
    public function getDefaultDriver(): string
    {
        throw new InvalidArgumentException('Pick a gateway with PaymentManager::gateway().');
    }

    public function gateway(PaymentGateway $gateway): GatewayDriver
    {
        return $this->driver($gateway->value);
    }

    /**
     * Gateways an organizer can pay a subscription with.
     *
     * @return list<PaymentGateway>
     */
    public function subscriptionGateways(): array
    {
        return [PaymentGateway::Bkash, PaymentGateway::Stripe];
    }

    public static function sandboxEnabled(): bool
    {
        return (bool) config('services.payments.sandbox', false);
    }

    protected function createDriver($driver): GatewayDriver
    {
        $gateway = PaymentGateway::tryFrom($driver) ?? throw new InvalidArgumentException("Unknown gateway [{$driver}].");
        $implementation = $this->config->get("services.payments.drivers.{$gateway->value}", 'sandbox');

        if ($implementation !== 'sandbox') {
            return parent::createDriver($implementation);
        }

        if (! self::sandboxEnabled()) {
            throw new RuntimeException("No live driver is configured for [{$gateway->value}] and the sandbox is disabled.");
        }

        return new SandboxGateway($this->container->make('cache.store'), $gateway->value);
    }
}
