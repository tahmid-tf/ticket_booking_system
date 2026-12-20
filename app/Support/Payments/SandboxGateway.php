<?php

namespace App\Support\Payments;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Simulate payment and cancellation inside the app. PaymentManager checks that the sandbox
 * is enabled before creating this driver.
 */
class SandboxGateway implements GatewayDriver
{
    private const TTL_SECONDS = 3600;

    public function __construct(private Repository $cache, private string $gateway) {}

    public function checkout(CheckoutRequest $request): CheckoutSession
    {
        $gatewayReference = 'sbx_'.Str::lower(Str::random(24));

        $this->cache->put(self::key($gatewayReference), [
            'gateway' => $this->gateway,
            'reference' => $request->reference,
            'amount' => $request->amount,
            'description' => $request->description,
            'return_url' => $request->returnUrl,
            'status' => PaymentStatus::Initiated->value,
        ], self::TTL_SECONDS);

        return new CheckoutSession($gatewayReference, route('payments.sandbox.show', $gatewayReference));
    }

    /**
     * Look up the simulated checkout by reference and check its gateway so a test payment
     * cannot be confirmed through a different provider.
     */
    public function verify(string $gatewayReference): PaymentResult
    {
        $checkout = $this->cache->get(self::key($gatewayReference));

        if ($checkout === null || $checkout['gateway'] !== $this->gateway) {
            return new PaymentResult(PaymentStatus::Failed, $gatewayReference, 0, payload: ['error' => 'unknown_checkout']);
        }

        $status = PaymentStatus::from($checkout['status']);

        return new PaymentResult(
            status: $status,
            gatewayReference: $gatewayReference,
            amount: $checkout['amount'],
            transactionId: $status === PaymentStatus::Succeeded ? 'SBX'.strtoupper(substr(md5($gatewayReference), 0, 10)) : null,
            method: $this->gateway,
            payload: $checkout,
        );
    }

    public function refund(string $transactionId, string $gatewayReference, int $amount, string $reason): RefundResult
    {
        return new RefundResult(RefundStatus::Succeeded, 'SBXR'.strtoupper(Str::random(10)), ['transaction_id' => $transactionId, 'amount' => $amount]);
    }

    /**
     * The sandbox has no webhooks: its checkout page returns the buyer directly.
     */
    public function parseWebhook(Request $request): ?WebhookNotice
    {
        return null;
    }

    /**
     * @return array{gateway: string, reference: string, amount: int, description: string, return_url: string, status: string}|null
     */
    public static function find(Repository $cache, string $gatewayReference): ?array
    {
        return $cache->get(self::key($gatewayReference));
    }

    public static function complete(Repository $cache, string $gatewayReference, PaymentStatus $status): void
    {
        $checkout = $cache->get(self::key($gatewayReference));

        if ($checkout !== null && $checkout['status'] === PaymentStatus::Initiated->value) {
            $cache->put(self::key($gatewayReference), ['status' => $status->value] + $checkout, self::TTL_SECONDS);
        }
    }

    private static function key(string $gatewayReference): string
    {
        return 'sandbox-payment:'.$gatewayReference;
    }
}
