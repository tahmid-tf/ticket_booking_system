<?php

namespace App\Support\Checkout;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Payments\PaymentManager;
use App\Support\Payments\RefundResult;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Refunds go back to the original payment method.
 *
 * - Whole order: tickets are voided and their stock goes back on sale. The buyer
 *   gets the face value, plus the fees when $includeFees (always when the
 *   organizer cancels). The organizer's ledger gives back the whole sale.
 * - Partial amount: a goodwill refund; tickets stay valid and the organizer's
 *   ledger is debited by the amount.
 */
class Refunds
{
    public function __construct(private PaymentManager $payments, private Inventory $inventory) {}

    public function refundOrder(Order $order, string $reason, ?User $requestedBy = null, bool $includeFees = true, ?int $amount = null): Refund
    {
        $wholeOrder = $amount === null;

        $refund = DB::transaction(function () use ($order, $reason, $requestedBy, $includeFees, $amount, $wholeOrder) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->isPaid()) {
                throw new CheckoutException(__('Only paid orders can be refunded.'));
            }

            $refundable = $order->total - $this->refunded($order);
            $amount ??= $includeFees ? $refundable : min($refundable, max(0, $order->subtotal - $order->discount - $this->refunded($order)));

            if ($amount < 0 || $amount > $refundable || (! $wholeOrder && $amount === 0)) {
                throw new CheckoutException(__('You can refund up to :amount.', ['amount' => number_format($refundable / 100, 2)]));
            }

            return Refund::create([
                'order_id' => $order->id,
                'payment_id' => $order->payments()->where('status', PaymentStatus::Succeeded)->latest('id')->value('id'),
                'requested_by' => $requestedBy?->id,
                'amount' => $amount,
                'includes_fees' => $includeFees,
                'reason' => $reason,
                'status' => RefundStatus::Processing,
            ]);
        });

        $result = $this->sendToGateway($refund->payment, $refund->amount, $reason);

        return DB::transaction(function () use ($refund, $result, $wholeOrder) {
            $order = Order::whereKey($refund->order_id)->lockForUpdate()->firstOrFail();
            $refund->update(['status' => $result->status, 'gateway_refund_id' => $result->gatewayRefundId, 'payload' => $result->payload, 'processed_at' => $result->status === RefundStatus::Succeeded ? now() : null]);

            if ($result->status !== RefundStatus::Failed) {
                $this->settle($order, $refund, $wholeOrder);
            }

            return $refund;
        });
    }

    /**
     * Refund a payment that has no order to go with it: paid twice, or paid after
     * the tickets were sold to someone else. Nothing was booked, so no ledger entry.
     */
    public function refundPayment(Payment $payment, string $reason): Refund
    {
        $refund = Refund::create([
            'order_id' => $payment->order_id,
            'payment_id' => $payment->id,
            'amount' => $payment->amount,
            'includes_fees' => true,
            'reason' => $reason,
            'status' => RefundStatus::Processing,
        ]);

        $result = $this->sendToGateway($payment, $payment->amount, $reason);
        $refund->update(['status' => $result->status, 'gateway_refund_id' => $result->gatewayRefundId, 'payload' => $result->payload, 'processed_at' => $result->status === RefundStatus::Succeeded ? now() : null]);

        if ($result->status === RefundStatus::Succeeded) {
            $payment->update(['status' => PaymentStatus::Refunded]);
        }

        return $refund;
    }

    /**
     * Record that staff sent a manual refund (payment methods without a refund API).
     * Tickets and the ledger were already settled when the refund was recorded.
     */
    public function markSentManually(Refund $refund, string $reference, User $staff): Refund
    {
        if ($refund->status !== RefundStatus::Pending) {
            throw new CheckoutException(__('Only refunds waiting to be sent manually can be marked refunded.'));
        }

        $refund->update(['status' => RefundStatus::Succeeded, 'gateway_refund_id' => $reference, 'processed_at' => now()]);
        activity('orders')->causedBy($staff)->performedOn($refund)->withProperties(['reference' => $reference, 'amount' => $refund->amount])->log('refund_sent_manually');

        return $refund;
    }

    /**
     * Void tickets, restock and book the refund. A pending (manual) refund still
     * voids the tickets: the buyer is owed the money either way.
     */
    private function settle(Order $order, Refund $refund, bool $wholeOrder): void
    {
        $organizerShare = $wholeOrder ? $this->remainingOrganizerNet($order) : min($refund->amount, $this->remainingOrganizerNet($order));

        if ($organizerShare > 0) {
            LedgerEntry::record($order->organization, LedgerEntryType::Refund, -$organizerShare, [
                'event_id' => $order->event_id, 'order_id' => $order->id, 'refund_id' => $refund->id,
                'description' => __('Refund for order :reference', ['reference' => $order->reference]),
            ]);
        }

        if ($wholeOrder) {
            $tickets = $order->tickets()->where('status', TicketStatus::Valid)->get();
            $order->tickets()->whereKey($tickets->modelKeys())->update(['status' => TicketStatus::Void]);
            $this->inventory->restock($tickets);
        }

        $order->update(['status' => $wholeOrder || $this->refunded($order) >= $order->total ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded]);
    }

    private function sendToGateway(?Payment $payment, int $amount, string $reason): RefundResult
    {
        if ($payment === null || $amount === 0) {
            return new RefundResult(RefundStatus::Succeeded, payload: ['note' => 'nothing_to_send']);
        }

        try {
            return $this->payments->gateway($payment->gateway)->refund((string) $payment->gateway_txn_id, (string) $payment->gateway_payment_id, $amount, $reason);
        } catch (Throwable $exception) {
            report($exception);

            return new RefundResult(RefundStatus::Failed, payload: ['error' => $exception->getMessage()]);
        }
    }

    /**
     * Money already returned or on its way back to the buyer.
     */
    private function refunded(Order $order): int
    {
        return (int) $order->refunds()->whereIn('status', [RefundStatus::Succeeded, RefundStatus::Pending, RefundStatus::Processing])->sum('amount');
    }

    private function remainingOrganizerNet(Order $order): int
    {
        $alreadyDebited = -1 * (int) LedgerEntry::where('order_id', $order->id)->where('type', LedgerEntryType::Refund)->sum('amount');

        return max(0, $order->organizer_net - $alreadyDebited);
    }
}
