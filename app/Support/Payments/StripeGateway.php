<?php

namespace App\Support\Payments;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Checkout through the REST API (no SDK). We never see card numbers:
 * the buyer pays on Stripe's hosted page (PCI DSS SAQ-A).
 */
class StripeGateway implements GatewayDriver
{
    private const API = 'https://api.stripe.com/v1';

    /** Seconds a webhook signature stays valid (replay protection). */
    private const TOLERANCE = 300;

    /**
     * @param  array{secret: string|null, webhook_secret: string|null}  $config
     */
    public function __construct(private array $config) {}

    public function checkout(CheckoutRequest $request): CheckoutSession
    {
        // {CHECKOUT_SESSION_ID} is filled in by Stripe and must stay unencoded.
        $returnUrl = $request->returnUrl.(str_contains($request->returnUrl, '?') ? '&' : '?').'reference={CHECKOUT_SESSION_ID}';

        $session = $this->http()->withHeaders(['Idempotency-Key' => 'checkout-'.$request->reference])->asForm()->post('/checkout/sessions', array_filter([
            'mode' => 'payment',
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
            'client_reference_id' => $request->reference,
            'customer_email' => $request->customerEmail,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => ['currency' => 'bdt', 'unit_amount' => $request->amount, 'product_data' => ['name' => $request->description]],
            ]],
            'metadata' => ['reference' => $request->reference],
            'payment_intent_data' => ['metadata' => ['reference' => $request->reference]],
        ]))->throw()->json();

        return new CheckoutSession($session['id'], $session['url']);
    }

    /**
     * Treat a paid session as successful and an expired unpaid session as cancelled. Keep
     * other sessions open for a later check.
     */
    public function verify(string $gatewayReference): PaymentResult
    {
        $session = $this->http()->get('/checkout/sessions/'.urlencode($gatewayReference))->throw()->json();

        $status = match (true) {
            ($session['payment_status'] ?? null) === 'paid' => PaymentStatus::Succeeded,
            ($session['status'] ?? null) === 'expired' => PaymentStatus::Cancelled,
            default => PaymentStatus::Initiated,
        };

        return new PaymentResult(
            status: $status,
            gatewayReference: $gatewayReference,
            amount: (int) ($session['amount_total'] ?? 0),
            transactionId: is_array($session['payment_intent'] ?? null) ? $session['payment_intent']['id'] : ($session['payment_intent'] ?? null),
            method: 'card',
            payload: $session,
        );
    }

    public function refund(string $transactionId, string $gatewayReference, int $amount, string $reason): RefundResult
    {
        $refund = $this->http()->withHeaders(['Idempotency-Key' => 'refund-'.$transactionId.'-'.$amount.'-'.md5($reason)])->asForm()
            ->post('/refunds', ['payment_intent' => $transactionId, 'amount' => $amount, 'metadata' => ['reason' => mb_substr($reason, 0, 500)]])
            ->throw()->json();

        $status = match ($refund['status'] ?? null) {
            'succeeded' => RefundStatus::Succeeded,
            'pending', 'requires_action' => RefundStatus::Pending,
            default => RefundStatus::Failed,
        };

        return new RefundResult($status, $refund['id'] ?? null, $refund);
    }

    /**
     * Check the signature against the original request body before decoding it. Only
     * checkout session events need payment verification here.
     */
    public function parseWebhook(Request $request): ?WebhookNotice
    {
        $payload = $request->getContent();
        $this->assertSignature($payload, (string) $request->header('Stripe-Signature'));

        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            throw new InvalidWebhook('Unreadable Stripe event.');
        }

        if (! str_starts_with($event['type'], 'checkout.session.')) {
            return null;
        }

        return new WebhookNotice($event['id'], $event['type'], $event['data']['object']['id'] ?? null, $event);
    }

    private function assertSignature(string $payload, string $header): void
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key][] = $value;
        }

        $timestamp = (int) ($parts['t'][0] ?? 0);
        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, (string) $this->config['webhook_secret']);

        $valid = collect($parts['v1'] ?? [])->contains(fn (string $signature) => hash_equals($expected, $signature));

        if (! $valid || abs(time() - $timestamp) > self::TOLERANCE || empty($this->config['webhook_secret'])) {
            throw new InvalidWebhook('Stripe signature check failed.');
        }
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::API)->withBasicAuth((string) $this->config['secret'], '')->acceptJson()->timeout(30);
    }
}
