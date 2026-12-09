<?php

namespace App\Support\Payments;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * bKash Tokenized Checkout (v1.2.0-beta): grant token → create → buyer pays on
 * bKash → callback → execute. verify() runs execute when the payment is still
 * Initiated, so whichever of the return page or reconciliation comes first
 * completes it; a second execute is answered by the status query.
 */
class BkashGateway implements GatewayDriver
{
    private const SUCCESS = '0000';

    /**
     * @param  array{base_url: string|null, app_key: string|null, app_secret: string|null, username: string|null, password: string|null}  $config
     */
    public function __construct(private array $config, private Repository $cache) {}

    public function checkout(CheckoutRequest $request): CheckoutSession
    {
        $response = $this->call('/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => $request->customerPhone ?: $request->reference,
            'callbackURL' => $request->returnUrl,
            'amount' => self::taka($request->amount),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $request->reference,
        ]);

        if (($response['statusCode'] ?? null) !== self::SUCCESS || empty($response['bkashURL'])) {
            throw new RuntimeException('bKash create payment failed: '.($response['statusMessage'] ?? 'unknown error'));
        }

        return new CheckoutSession($response['paymentID'], $response['bkashURL']);
    }

    public function verify(string $gatewayReference): PaymentResult
    {
        $status = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $gatewayReference]);

        if (($status['transactionStatus'] ?? null) === 'Initiated') {
            $executed = $this->call('/tokenized/checkout/execute', ['paymentID' => $gatewayReference]);

            if (($executed['statusCode'] ?? null) === self::SUCCESS) {
                $status = $executed;
            } else {
                // Another request may have executed it first: ask again before calling it failed.
                $status = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $gatewayReference]);

                if (($status['transactionStatus'] ?? null) === 'Initiated') {
                    return new PaymentResult(PaymentStatus::Failed, $gatewayReference, 0, payload: ['error' => $executed['statusMessage'] ?? 'execute_failed'] + $executed);
                }
            }
        }

        $paymentStatus = match ($status['transactionStatus'] ?? null) {
            'Completed' => PaymentStatus::Succeeded,
            'Initiated' => PaymentStatus::Initiated,
            'Cancelled' => PaymentStatus::Cancelled,
            default => PaymentStatus::Failed,
        };

        return new PaymentResult(
            status: $paymentStatus,
            gatewayReference: $gatewayReference,
            amount: self::paisa($status['amount'] ?? '0'),
            transactionId: $status['trxID'] ?? null,
            method: 'bkash',
            payload: $status,
        );
    }

    public function refund(string $transactionId, string $gatewayReference, int $amount, string $reason): RefundResult
    {
        $response = $this->call('/tokenized/checkout/payment/refund', [
            'paymentID' => $gatewayReference,
            'trxID' => $transactionId,
            'amount' => self::taka($amount),
            'sku' => 'tickets',
            'reason' => mb_substr($reason, 0, 255),
        ]);

        $completed = ($response['statusCode'] ?? null) === self::SUCCESS && ($response['transactionStatus'] ?? null) === 'Completed';

        return new RefundResult($completed ? RefundStatus::Succeeded : RefundStatus::Failed, $response['refundTrxID'] ?? null, $response);
    }

    /**
     * Tokenized Checkout reports results through the callback, not webhooks.
     */
    public function parseWebhook(Request $request): ?WebhookNotice
    {
        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $path, array $body): array
    {
        return $this->http()->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => $this->config['app_key']])
            ->post($path, $body)->throw()->json() ?? [];
    }

    /**
     * id_token lasts an hour; refresh a little early.
     */
    private function token(): string
    {
        return $this->cache->remember('bkash:id_token:'.md5((string) $this->config['app_key']), 3300, function () {
            $response = $this->http()->retry(2, 500, throw: false)->withHeaders(['username' => $this->config['username'], 'password' => $this->config['password']])
                ->post('/tokenized/checkout/token/grant', ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']])
                ->throw()->json();

            return $response['id_token'] ?? throw new RuntimeException('bKash token grant failed: '.($response['statusMessage'] ?? 'unknown error'));
        });
    }

    /**
     * No automatic retries: repeating execute or refund after a timeout could report
     * a completed payment as failed. Reconciliation retries safely later.
     */
    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))->acceptJson()->asJson()->timeout(30);
    }

    private static function taka(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }

    private static function paisa(string|int|float $taka): int
    {
        return (int) round((float) $taka * 100);
    }
}
