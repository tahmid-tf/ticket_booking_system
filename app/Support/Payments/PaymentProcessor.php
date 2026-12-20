<?php

namespace App\Support\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Inventory;
use App\Support\Checkout\OrderFulfiller;
use App\Support\Checkout\Refunds;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Starts gateway checkouts for orders and applies verified results.
 *
 * apply() is idempotent: the browser return, a webhook and a retried job can all
 * report the same payment, and only the first success issues tickets.
 */
class PaymentProcessor
{
    public function __construct(
        private PaymentManager $payments,
        private Inventory $inventory,
        private OrderFulfiller $fulfiller,
        private Refunds $refunds,
    ) {}

    /**
     * Extend the reservation and record the amount for this attempt before opening
     * checkout. Save the gateway's reference for the return page and reconciliation job.
     */
    public function begin(Order $order, PaymentGateway $gateway): CheckoutSession
    {
        if (! $order->isPending() || $order->isExpired()) {
            throw new CheckoutException(__('Your tickets are no longer held. Please choose them again.'));
        }

        $this->ensureTicketsCanBeIssued($order);
        $this->inventory->extendForPayment($order);

        $payment = Payment::create([
            'order_id' => $order->id,
            'gateway' => $gateway,
            'amount' => $order->total,
            'currency' => 'BDT',
            'status' => PaymentStatus::Initiated,
        ]);

        $session = $this->payments->gateway($gateway)->checkout(new CheckoutRequest(
            reference: $payment->ulid,
            amount: $order->total,
            description: __(':brand order :reference', ['brand' => config('brand.name'), 'reference' => $order->reference]),
            returnUrl: route('payments.return', $payment),
            customerName: $order->buyer_name,
            customerPhone: $order->buyer_phone,
            customerEmail: $order->buyer_email,
        ));

        $payment->update(['gateway_payment_id' => $session->gatewayReference]);
        $order->update(['gateway' => $gateway]);

        return $session;
    }

    /**
     * Never take money for an event whose tickets cannot be signed, e.g. when its
     * secret was saved with another APP_KEY.
     */
    private function ensureTicketsCanBeIssued(Order $order): void
    {
        try {
            $secret = $order->event->ticket_secret;
        } catch (DecryptException $exception) {
            report($exception);
            $secret = null;
        }

        if (blank($secret)) {
            throw new CheckoutException(__('This event cannot sell tickets right now. You have not been charged. Please contact the organizer.'));
        }
    }

    /**
     * Ask the gateway what happened, then apply it.
     */
    public function confirm(Payment $payment): Order
    {
        if ($payment->status === PaymentStatus::Succeeded || $payment->gateway_payment_id === null) {
            return $payment->order;
        }

        return $this->apply($payment, $this->payments->gateway($payment->gateway)->verify($payment->gateway_payment_id));
    }

    /**
     * A repeated confirmation for the same payment needs no action. A second
     * successful payment for the same order is a separate charge to refund.
     * Lock the order first so competing attempts agree on which one paid for it.
     */
    public function apply(Payment $payment, PaymentResult $result): Order
    {
        $refundReason = null;

        $order = DB::transaction(function () use ($payment, $result, &$refundReason) {
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($payment->status, [PaymentStatus::Succeeded, PaymentStatus::Refunded], true) || $result->status === PaymentStatus::Initiated) {
                return $order;
            }

            if (! $result->succeeded()) {
                $payment->update(['status' => $result->status, 'failure_reason' => $result->payload['error'] ?? $result->status->value, 'payload' => $result->payload]);

                return $order;
            }

            if ($result->amount !== $payment->amount) {
                Log::warning('Payment amount mismatch', ['payment' => $payment->ulid, 'expected' => $payment->amount, 'received' => $result->amount]);
                $payment->update(['status' => PaymentStatus::Failed, 'failure_reason' => 'amount_mismatch', 'payload' => $result->payload]);

                return $order;
            }

            $payment->update([
                'status' => PaymentStatus::Succeeded,
                'gateway_txn_id' => $result->transactionId,
                'method' => $result->method,
                'payload' => $result->payload,
                'succeeded_at' => now(),
            ]);

            if ($order->isPaid()) {
                $refundReason = 'duplicate_payment';

                return $order;
            }

            // A hold can expire while the buyer pays. For a cancelled order,
            // Inventory::retake checks whether the original selection is still available.
            if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::Cancelled], true) || ! $this->fulfiller->fulfil($order)) {
                $refundReason = 'tickets_unavailable';
                $order->update(['status' => OrderStatus::Failed, 'failure_reason' => 'tickets_unavailable_after_payment']);
            }

            return $order->refresh();
        });

        if ($refundReason !== null) {
            $this->refunds->refundPayment($payment->refresh(), $refundReason);
        }

        return $order;
    }
}
