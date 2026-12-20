<?php

namespace App\Support\Payments;

use App\Enums\PaymentGateway;
use Illuminate\Support\Manager;
use InvalidArgumentException;
use RuntimeException;

/**
 * Choose a driver for each gateway from services.payments.drivers. The sandbox driver
 * requires services.payments.sandbox to be enabled.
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

    protected function createBkashDriver(): GatewayDriver
    {
        return new BkashGateway($this->config->get('services.bkash'), $this->container->make('cache.store'));
    }

    protected function createEpsDriver(): GatewayDriver
    {
        return new EpsGateway($this->config->get('services.eps'), $this->container->make('cache.store'));
    }

    protected function createStripeDriver(): GatewayDriver
    {
        return new StripeGateway($this->config->get('services.stripe'));
    }

    /**
     * Gateways a buyer can choose at checkout.
     *
     * @return list<PaymentGateway>
     */
    public function checkoutGateways(): array
    {
        return [PaymentGateway::Bkash, PaymentGateway::Eps, PaymentGateway::Stripe];
    }

    /**
     * Resolve the configured implementation for the selected gateway. Reject a sandbox
     * mapping when simulated payments are disabled.
     */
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
