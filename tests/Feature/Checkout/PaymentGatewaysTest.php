<?php

namespace Tests\Feature\Checkout;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Jobs\ConfirmPayment;
use App\Models\Payment;
use App\Models\PaymentWebhook;
use App\Models\Refund;
use App\Support\Checkout\Inventory;
use App\Support\Payments\PaymentManager;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentGatewaysTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    private const BKASH = 'https://bkash.test';

    private const EPS = 'https://eps.test';

    private const STRIPE_WEBHOOK_SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.payments.drivers' => ['bkash' => 'bkash', 'eps' => 'eps', 'stripe' => 'stripe'],
            'services.bkash' => ['base_url' => self::BKASH, 'app_key' => 'key', 'app_secret' => 'secret', 'username' => 'user', 'password' => 'pass'],
            'services.eps' => ['base_url' => self::EPS, 'merchant_id' => 'm1', 'store_id' => 's1', 'username' => 'eps-user', 'password' => 'pass', 'hash_key' => 'hash-key'],
            'services.stripe' => ['secret' => 'sk_test', 'webhook_secret' => self::STRIPE_WEBHOOK_SECRET],
        ]);
    }

    /**
     * Status before execute, execute status code, and what bKash reports afterwards.
     *
     * @return array<string, array{string, string, string, PaymentStatus, OrderStatus}>
     */
    public static function bkashOutcomes(): array
    {
        return [
            'paid' => ['Initiated', '0000', 'Completed', PaymentStatus::Succeeded, OrderStatus::Paid],
            'execute refused' => ['Initiated', '2056', 'Initiated', PaymentStatus::Failed, OrderStatus::Pending],
            'already executed elsewhere' => ['Initiated', '2062', 'Completed', PaymentStatus::Succeeded, OrderStatus::Paid],
            'cancelled' => ['Cancelled', '0000', 'Cancelled', PaymentStatus::Cancelled, OrderStatus::Pending],
        ];
    }

    #[DataProvider('bkashOutcomes')]
    public function test_bkash_callback_is_verified_server_to_server(string $before, string $executeCode, string $after, PaymentStatus $paymentStatus, OrderStatus $orderStatus): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 2]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $total = $order->fresh()->total;

        $amount = number_format($total / 100, 2, '.', '');
        Http::fake([
            self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok', 'statusCode' => '0000']),
            self::BKASH.'/tokenized/checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR0011abc', 'bkashURL' => 'https://pay.bka.sh/TR0011abc']),
            self::BKASH.'/tokenized/checkout/payment/status' => Http::sequence()
                ->push(['transactionStatus' => $before, 'amount' => $amount])
                ->push(['transactionStatus' => $after, 'amount' => $amount, 'trxID' => 'BKX123']),
            self::BKASH.'/tokenized/checkout/execute' => Http::response(
                $executeCode === '0000' ? ['statusCode' => '0000', 'transactionStatus' => 'Completed', 'amount' => $amount, 'trxID' => 'BKX123'] : ['statusCode' => $executeCode, 'statusMessage' => 'Refused'],
            ),
        ]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash'])->assertRedirect('https://pay.bka.sh/TR0011abc');
        $payment = Payment::sole();

        // Query parameters from the buyer's browser are ignored; bKash is asked directly.
        $this->get(route('payments.return', $payment).'?status=success&paymentID=TR0011abc');

        $this->assertSame($paymentStatus, $payment->fresh()->status);
        $this->assertSame($orderStatus, $order->fresh()->status);
        Http::assertSent(fn (Request $request) => $request->url() === self::BKASH.'/tokenized/checkout/create' && $request['amount'] === number_format($total / 100, 2, '.', '') && $request->hasHeader('Authorization', 'tok'));
    }

    public function test_a_paid_amount_that_does_not_match_the_order_is_not_accepted(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        Http::fake([
            self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok']),
            self::BKASH.'/tokenized/checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://pay.bka.sh/TR1']),
            self::BKASH.'/tokenized/checkout/payment/status' => Http::response(['transactionStatus' => 'Completed', 'amount' => '1.00', 'trxID' => 'BKX9']),
        ]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);
        $this->get(route('payments.return', Payment::sole()));

        $this->assertSame(PaymentStatus::Failed, Payment::sole()->status);
        $this->assertSame('amount_mismatch', Payment::sole()->failure_reason);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_a_bkash_status_error_leaves_the_payment_to_be_checked_again(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        Http::fake([
            self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok']),
            self::BKASH.'/tokenized/checkout/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR1', 'bkashURL' => 'https://pay.bka.sh/TR1']),
            self::BKASH.'/tokenized/checkout/payment/status' => Http::response(['errorCode' => '9999', 'errorMessage' => 'System error']),
        ]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash']);
        $this->get(route('payments.return', Payment::sole()))->assertRedirect(route('orders.show', $order));

        $this->assertSame(PaymentStatus::Initiated, Payment::sole()->status);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/execute'));
    }

    public function test_a_rejected_bkash_token_is_replaced_and_the_call_retried(): void
    {
        Http::fake([
            self::BKASH.'/tokenized/checkout/token/grant' => Http::sequence()->push(['id_token' => 'old'])->push(['id_token' => 'new']),
            self::BKASH.'/tokenized/checkout/payment/status' => function (Request $request) {
                return $request->hasHeader('Authorization', 'new')
                    ? Http::response(['transactionStatus' => 'Cancelled', 'amount' => '100.00'])
                    : Http::response(['message' => 'Unauthorized'], 401);
            },
        ]);

        $result = app(PaymentManager::class)->gateway(PaymentGateway::Bkash)->verify('TR1');

        $this->assertSame(PaymentStatus::Cancelled, $result->status);
    }

    /**
     * @return array<string, array{array<string, mixed>, RefundStatus}>
     */
    public static function bkashRefundReplies(): array
    {
        return [
            'with status code' => [['statusCode' => '0000', 'transactionStatus' => 'Completed', 'refundTrxID' => 'RF1'], RefundStatus::Succeeded],
            'without status code' => [['transactionStatus' => 'Completed', 'refundTrxID' => 'RF1'], RefundStatus::Succeeded],
            'error' => [['statusCode' => '2071', 'statusMessage' => 'Refund not allowed'], RefundStatus::Failed],
        ];
    }

    /**
     * @param  array<string, mixed>  $reply
     */
    #[DataProvider('bkashRefundReplies')]
    public function test_bkash_refund_replies_are_read_correctly(array $reply, RefundStatus $expected): void
    {
        Http::fake([
            self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['id_token' => 'tok']),
            self::BKASH.'/tokenized/checkout/payment/refund' => Http::response($reply),
        ]);

        $result = app(PaymentManager::class)->gateway(PaymentGateway::Bkash)->refund('BKX1', 'TR1', 10_000, 'Event cancelled');

        $this->assertSame($expected, $result->status);
    }

    public function test_the_bkash_check_command_reports_accepted_credentials(): void
    {
        Http::fake([self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'tok'])]);

        $this->artisan('bkash:check')->expectsOutputToContain('bKash accepted the credentials.')->assertSuccessful();
    }

    public function test_the_bkash_check_command_reports_refused_credentials(): void
    {
        Http::fake([self::BKASH.'/tokenized/checkout/token/grant' => Http::response(['statusCode' => '2079', 'statusMessage' => 'Invalid username and password'])]);

        $this->artisan('bkash:check')->expectsOutputToContain('Invalid username and password (2079)')->assertFailed();
    }

    public function test_an_eps_payment_reported_as_cancel_is_rechecked_with_a_fresh_token(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $amount = number_format($order->fresh()->total / 100, 2, '.', '');

        Http::fake([
            self::EPS.'/Auth/GetToken' => Http::sequence()->push(['token' => 'first-token'])->push(['token' => 'second-token']),
            self::EPS.'/EPSEngine/InitializeEPS' => Http::response(['RedirectURL' => 'https://pg.eps.com.bd/pay/1']),
            self::EPS.'/EPSEngine/CheckMerchantTransactionStatus*' => Http::sequence()
                ->push(['Status' => 'Cancel', 'TotalAmount' => $amount])
                ->push(['Status' => 'Success', 'TotalAmount' => $amount, 'EPSTransactionId' => 'EPS78']),
        ]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'eps']);
        $this->get(route('payments.return', Payment::sole()))->assertRedirect(route('checkout.show', $order));
        $this->assertSame(PaymentStatus::Initiated, Payment::sole()->status);

        $this->travel(5)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'CheckMerchantTransactionStatus') && $request->hasHeader('Authorization', 'Bearer second-token'));
    }

    public function test_eps_payment_is_signed_and_verified(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        $total = $order->fresh()->total;

        Http::fake([
            self::EPS.'/Auth/GetToken' => Http::response(['token' => 'eps-token']),
            self::EPS.'/EPSEngine/InitializeEPS' => Http::response(['RedirectURL' => 'https://pg.eps.com.bd/pay/1']),
            self::EPS.'/EPSEngine/CheckMerchantTransactionStatus*' => Http::response(['Status' => 'Success', 'TotalAmount' => number_format($total / 100, 2, '.', ''), 'EPSTransactionId' => 'EPS77', 'FinancialEntity' => 'Nagad']),
        ]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'eps'])->assertRedirect('https://pg.eps.com.bd/pay/1');
        $this->get(route('payments.return', Payment::sole()))->assertRedirect(route('orders.show', $order));

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame('EPS77', Payment::sole()->gateway_txn_id);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/Auth/GetToken')
            && $request->header('x-hash')[0] === base64_encode(hash_hmac('sha512', 'eps-user', 'hash-key', true)));
    }

    public function test_stripe_checkout_uses_an_idempotency_key(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);

        Http::fake(['https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/cs_test_1'])]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'stripe'])->assertRedirect('https://checkout.stripe.com/c/cs_test_1');

        $payment = Payment::sole();
        $this->assertSame('cs_test_1', $payment->gateway_payment_id);
        Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === 'checkout-'.$payment->ulid
            && $request['line_items'][0]['price_data']['unit_amount'] === $order->fresh()->total);
    }

    public function test_stripe_webhook_is_processed_once(): void
    {
        Queue::fake();
        $payment = $this->stripePayment();
        $payload = $this->stripeEvent('evt_1', $payment->gateway_payment_id);

        $this->postStripeWebhook($payload)->assertOk()->assertJson(['status' => 'accepted']);
        $this->postStripeWebhook($payload)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, PaymentWebhook::count());
        Queue::assertPushed(ConfirmPayment::class, 1);
    }

    public function test_stripe_webhook_with_a_bad_signature_is_rejected(): void
    {
        Queue::fake();
        $payment = $this->stripePayment();

        $this->postStripeWebhook($this->stripeEvent('evt_2', $payment->gateway_payment_id), secret: 'whsec_wrong')->assertStatus(400);

        $this->assertSame(0, PaymentWebhook::count());
        Queue::assertNothingPushed();
    }

    public function test_stale_stripe_webhook_signature_is_rejected(): void
    {
        Queue::fake();
        $payment = $this->stripePayment();

        $this->postStripeWebhook($this->stripeEvent('evt_3', $payment->gateway_payment_id), timestamp: time() - 600)->assertStatus(400);

        Queue::assertNothingPushed();
    }

    public function test_payment_after_the_hold_expired_still_issues_tickets_when_stock_remains(): void
    {
        config(['services.payments.drivers' => ['bkash' => 'sandbox', 'eps' => 'sandbox', 'stripe' => 'sandbox']]);
        $event = $this->onSaleEvent();
        $payment = $this->startSandboxPayment($event);

        $this->travel(Inventory::PAYMENT_MINUTES + 1)->minutes();
        $this->artisan('holds:release');
        $this->completeSandboxPayment($payment);

        $this->assertSame(OrderStatus::Paid, $payment->order->fresh()->status);
        $this->assertSame(1, $event->ticketTypes->first()->fresh()->quantity_sold);
    }

    public function test_payment_after_the_last_ticket_went_to_someone_else_is_refunded(): void
    {
        config(['services.payments.drivers' => ['bkash' => 'sandbox', 'eps' => 'sandbox', 'stripe' => 'sandbox']]);
        $event = $this->onSaleEvent(ticketAttributes: ['quantity' => 1]);
        $payment = $this->startSandboxPayment($event);

        // The first buyer's hold runs out and a second buyer takes the last ticket.
        $this->travel(Inventory::PAYMENT_MINUTES + 1)->minutes();
        $this->flushSession();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1])->assertRedirect();
        $this->flushSession();

        $this->completeSandboxPayment($payment);

        $order = $payment->order->fresh();
        $this->assertSame(OrderStatus::Failed, $order->status);
        $this->assertSame('tickets_unavailable_after_payment', $order->failure_reason);
        $this->assertSame(0, $order->tickets()->count());
        $this->assertSame(PaymentStatus::Refunded, $payment->fresh()->status);
        $this->assertSame(RefundStatus::Succeeded, Refund::sole()->status);
        $this->assertSame($payment->amount, Refund::sole()->amount);
        $this->assertSame(1, $event->ticketTypes->first()->fresh()->quantity_held);
    }

    public function test_the_waiting_page_settles_a_payment_that_was_not_confirmed_on_return(): void
    {
        config(['services.payments.drivers' => ['bkash' => 'sandbox', 'eps' => 'sandbox', 'stripe' => 'sandbox']]);
        $payment = $this->startSandboxPayment($this->onSaleEvent());
        $this->post(route('payments.sandbox.complete', $payment->gateway_payment_id), ['outcome' => 'pay']);

        $this->get(route('orders.show', $payment->order))->assertOk();

        $order = $payment->order->fresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(1, $order->tickets()->count());
    }

    public function test_no_payment_is_started_when_the_events_tickets_cannot_be_signed(): void
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        DB::table('events')->where('id', $event->id)->update(['ticket_secret' => (new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('secret')]);

        $this->post(route('checkout.pay', $order), ['gateway' => 'bkash'])->assertRedirect(route('checkout.show', $order))->assertSessionHas('error');

        $this->assertSame(0, Payment::count());
    }

    public function test_the_reconciler_settles_payments_whose_buyer_never_returned(): void
    {
        config(['services.payments.drivers' => ['bkash' => 'sandbox', 'eps' => 'sandbox', 'stripe' => 'sandbox']]);
        $event = $this->onSaleEvent();
        $payment = $this->startSandboxPayment($event);
        $this->post(route('payments.sandbox.complete', $payment->gateway_payment_id), ['outcome' => 'pay']);

        $this->travel(3)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(OrderStatus::Paid, $payment->order->fresh()->status);
    }

    private function stripePayment(): Payment
    {
        $event = $this->onSaleEvent();
        $this->holdTickets($event, [$event->ticketTypes->first()->id => 1]);
        $order = $this->latestOrder();
        $this->fillDetails($order);
        Http::fake(['https://api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_9', 'url' => 'https://checkout.stripe.com/c/cs_test_9'])]);
        $this->post(route('checkout.pay', $order), ['gateway' => 'stripe']);

        return Payment::sole();
    }

    private function stripeEvent(string $id, string $sessionId): string
    {
        return (string) json_encode(['id' => $id, 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => $sessionId]]]);
    }

    private function postStripeWebhook(string $payload, string $secret = self::STRIPE_WEBHOOK_SECRET, ?int $timestamp = null): TestResponse
    {
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', route('payments.webhook', 'stripe'), [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}", 'CONTENT_TYPE' => 'application/json'], $payload);
    }
}
