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
 * EPS (Easy Payment System): one hosted page for Nagad, Rocket, other wallets,
 * internet banking and local cards. Every call is signed with an x-hash header:
 * base64(HMAC-SHA512(hash key, value)).
 */
class EpsGateway implements GatewayDriver
{
    /** EPS tokens stop working about five minutes after they are issued. */
    private const TOKEN_SECONDS = 120;

    /**
     * @param  array{base_url: string|null, merchant_id: string|null, store_id: string|null, username: string|null, password: string|null, hash_key: string|null}  $config
     */
    public function __construct(private array $config, private Repository $cache) {}

    public function checkout(CheckoutRequest $request): CheckoutSession
    {
        // EPS wants a numeric merchant transaction id, unique per attempt.
        $merchantTransactionId = now()->format('ymdHis').random_int(100000, 999999);

        $response = $this->http($merchantTransactionId)->post('/EPSEngine/InitializeEPS', [
            'merchantId' => $this->config['merchant_id'],
            'storeId' => $this->config['store_id'],
            'CustomerOrderId' => $request->reference,
            'merchantTransactionId' => $merchantTransactionId,
            'transactionTypeId' => 1,
            'financialEntityId' => 0,
            'transitionStatusId' => 0,
            'totalAmount' => number_format($request->amount / 100, 2, '.', ''),
            'ipAddress' => request()->ip(),
            'version' => '1',
            'successUrl' => $request->returnUrl,
            'failUrl' => $request->returnUrl,
            'cancelUrl' => $request->returnUrl,
            'customerName' => $request->customerName ?: 'Customer',
            'customerEmail' => $request->customerEmail ?: 'noreply@example.com',
            'CustomerAddress' => 'Bangladesh',
            'CustomerCity' => 'Dhaka',
            'CustomerState' => 'Dhaka',
            'CustomerPostcode' => '1000',
            'CustomerCountry' => 'BD',
            'CustomerPhone' => $request->customerPhone ?: '',
            'ProductName' => mb_substr($request->description, 0, 100),
            'ProductProfile' => 'general',
            'ProductCategory' => 'Tickets',
            'NoOfItem' => '1',
        ])->throw()->json();

        if (empty($response['RedirectURL'])) {
            throw new RuntimeException('EPS initialize failed: '.($response['ErrorMessage'] ?? 'unknown error'));
        }

        return new CheckoutSession($merchantTransactionId, $response['RedirectURL']);
    }

    public function verify(string $gatewayReference): PaymentResult
    {
        $response = $this->http($gatewayReference)
            ->get('/EPSEngine/CheckMerchantTransactionStatus', ['merchantTransactionId' => $gatewayReference])
            ->throw()->json() ?? [];

        $status = match (strtolower((string) ($response['Status'] ?? ''))) {
            'success' => PaymentStatus::Succeeded,
            // EPS reports "Cancel" from the moment a payment is created until it is
            // paid, so it only means "not paid yet" and we must keep checking.
            'cancel', 'cancelled', 'pending', 'initiated', '' => PaymentStatus::Initiated,
            default => PaymentStatus::Failed,
        };

        return new PaymentResult(
            status: $status,
            gatewayReference: $gatewayReference,
            amount: (int) round((float) ($response['TotalAmount'] ?? 0) * 100),
            transactionId: $response['EPSTransactionId'] ?? null,
            method: isset($response['FinancialEntity']) ? strtolower((string) $response['FinancialEntity']) : 'eps',
            payload: $response,
        );
    }

    /**
     * EPS has no refund API for merchants; refunds are requested from EPS and
     * marked done by finance. Recorded as pending so nobody forgets.
     */
    public function refund(string $transactionId, string $gatewayReference, int $amount, string $reason): RefundResult
    {
        return new RefundResult(RefundStatus::Pending, payload: ['note' => 'manual_refund_required', 'eps_transaction_id' => $transactionId]);
    }

    public function parseWebhook(Request $request): ?WebhookNotice
    {
        return null;
    }

    private function http(string $hashValue): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))->acceptJson()->asJson()->timeout(30)
            ->withHeaders(['x-hash' => $this->hash($hashValue)])
            ->withToken($this->token());
    }

    private function token(): string
    {
        return $this->cache->remember('eps:token:'.md5((string) $this->config['username']), self::TOKEN_SECONDS, function () {
            $response = Http::baseUrl(rtrim((string) $this->config['base_url'], '/'))->acceptJson()->asJson()->timeout(30)
                ->withHeaders(['x-hash' => $this->hash((string) $this->config['username'])])
                ->post('/Auth/GetToken', ['userName' => $this->config['username'], 'password' => $this->config['password']])
                ->throw()->json();

            return $response['token'] ?? throw new RuntimeException('EPS token request failed: '.($response['errorMessage'] ?? 'unknown error'));
        });
    }

    private function hash(string $value): string
    {
        return base64_encode(hash_hmac('sha512', $value, (string) $this->config['hash_key'], true));
    }
}
