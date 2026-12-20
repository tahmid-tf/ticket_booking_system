<?php

namespace App\Support\Payments;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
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
            throw new RuntimeException('bKash create payment failed: '.self::error($response));
        }

        return new CheckoutSession($response['paymentID'], $response['bkashURL']);
    }

    /**
     * Check the current payment state before executing an initiated payment. If execution
     * fails, query again in case another request already completed it.
     */
    public function verify(string $gatewayReference): PaymentResult
    {
        $status = $this->status($gatewayReference);

        if ($status['transactionStatus'] === 'Initiated') {
            $executed = $this->call('/tokenized/checkout/execute', ['paymentID' => $gatewayReference]);

            if (($executed['statusCode'] ?? null) === self::SUCCESS && isset($executed['transactionStatus'])) {
                $status = $executed;
            } else {
                // Another request may have executed it first: ask again before calling it failed.
                $status = $this->status($gatewayReference);

                if ($status['transactionStatus'] === 'Initiated') {
                    return new PaymentResult(PaymentStatus::Failed, $gatewayReference, 0, payload: ['error' => self::error($executed)] + $executed);
                }
            }
        }

        $paymentStatus = match ($status['transactionStatus']) {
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

        // Some refund responses omit statusCode; an error always carries one that isn't 0000.
        $completed = ($response['statusCode'] ?? self::SUCCESS) === self::SUCCESS
            && ($response['transactionStatus'] ?? null) === 'Completed'
            && ! empty($response['refundTrxID']);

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
     * Request a fresh token, bypassing the cache, to prove the credentials work.
     *
     * @throws RuntimeException when bKash refuses the credentials
     */
    public function checkCredentials(): void
    {
        $this->cache->forget($this->tokenCacheKey());
        $this->token();
    }

    /**
     * Query a payment. A reply without a transaction status is an error
     * (expired token, unknown payment, bKash hiccup), not a verdict on the
     * payment, so it throws and the payment is checked again later.
     *
     * @return array<string, mixed>&array{transactionStatus: string}
     */
    private function status(string $paymentId): array
    {
        $status = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $paymentId]);

        if (empty($status['transactionStatus'])) {
            throw new RuntimeException('bKash payment status unavailable: '.self::error($status));
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $path, array $body): array
    {
        $response = $this->send($path, $body);

        // A revoked or expired token: drop it and try once more with a fresh one.
        if ($response->status() === 401) {
            $this->cache->forget($this->tokenCacheKey());
            $response = $this->send($path, $body);
        }

        return $response->throw()->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function send(string $path, array $body): Response
    {
        return $this->http()->withHeaders(['Authorization' => $this->token(), 'X-APP-Key' => $this->config['app_key']])->post($path, $body);
    }

    /**
     * id_token lasts an hour; refresh a little early.
     */
    private function token(): string
    {
        return $this->cache->remember($this->tokenCacheKey(), 3300, function () {
            $response = $this->http()->retry(2, 500, throw: false)->withHeaders(['username' => $this->config['username'], 'password' => $this->config['password']])
                ->post('/tokenized/checkout/token/grant', ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']]);

            $body = $response->json() ?? [];

            if (empty($body['id_token'])) {
                throw new RuntimeException("bKash token grant failed (HTTP {$response->status()}): ".self::error($body));
            }

            return $body['id_token'];
        });
    }

    private function tokenCacheKey(): string
    {
        return 'bkash:id_token:'.md5($this->config['base_url'].'|'.$this->config['app_key']);
    }

    /**
     * No automatic retries: repeating execute or refund after a timeout could report
     * a completed payment as failed. Reconciliation retries safely later.
     */
    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))->acceptJson()->asJson()->timeout(30);
    }

    /**
     * bKash reports errors as statusCode/statusMessage or errorCode/errorMessage.
     *
     * @param  array<string, mixed>  $response
     */
    private static function error(array $response): string
    {
        $code = $response['errorCode'] ?? $response['statusCode'] ?? null;
        $message = $response['errorMessage'] ?? $response['statusMessage'] ?? $response['message'] ?? 'unknown error';

        return $code ? "{$message} ({$code})" : (string) $message;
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
