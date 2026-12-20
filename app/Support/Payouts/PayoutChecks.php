<?php

namespace App\Support\Payouts;

use App\Enums\LedgerEntryType;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\Refund;
use App\Models\Ticket;
use App\Support\Money;

/**
 * Compare the ledger with orders and confirmed gateway payments. Flag differences for
 * finance staff to investigate before paying the organizer.
 */
class PayoutChecks
{
    /**
     * Compare paid orders with ledger entries and gateway receipts before a payout. Exclude
     * manual entries because the platform collected no payment for them.
     *
     * @return list<array{ok: bool, label: string, detail: string|null}>
     */
    public function for(Event $event, PayoutBreakdown $breakdown, ?PayoutAccount $account): array
    {
        $paidOrders = Order::where('event_id', $event->id)->whereNotNull('paid_at')->whereNull('entered_at');

        $orderNet = (int) (clone $paidOrders)->sum('organizer_net');
        $ledgerNet = (int) LedgerEntry::where('event_id', $event->id)
            ->whereNotNull('order_id')
            ->whereIn('type', [LedgerEntryType::Sale, LedgerEntryType::PlatformFee, LedgerEntryType::GatewayFee, LedgerEntryType::Vat])
            ->sum('amount');

        $orderTotal = (int) (clone $paidOrders)->sum('total');
        $received = (int) Payment::where('status', PaymentStatus::Succeeded)->whereIn('order_id', (clone $paidOrders)->select('id'))->sum('amount');

        $openRefunds = Refund::whereIn('status', [RefundStatus::Pending, RefundStatus::Processing, RefundStatus::Failed])
            ->whereIn('order_id', Order::where('event_id', $event->id)->select('id'))
            ->count();

        $checkedIn = Ticket::where('event_id', $event->id)->where('status', TicketStatus::Used)->count();

        return [
            ...($event->cancellation_requested_at === null ? [] : [$this->check($checkedIn === 0, __('Nobody has checked in'), trans_choice('{1} 1 ticket was already checked in. Ask the organizer if the event took place.|[2,*] :count tickets were already checked in. Ask the organizer if the event took place.', max(1, $checkedIn), ['count' => $checkedIn]))]),
            $this->check($breakdown->addsUp(), __('The calculation adds up'), __('The lines do not add up to the ledger total. Do not pay before this is explained.')),
            $this->check($orderNet === $ledgerNet, __('Every paid order is on the ledger'), __('Orders say :orders, the ledger says :ledger.', ['orders' => Money::format($orderNet), 'ledger' => Money::format($ledgerNet)])),
            $this->check($orderTotal === $received, __('Payments received match the orders'), __('Orders come to :orders, the payment gateways confirmed :received.', ['orders' => Money::format($orderTotal), 'received' => Money::format($received)])),
            $this->check($openRefunds === 0, __('No unfinished refunds'), trans_choice('{1} 1 refund has not reached the buyer yet.|[2,*] :count refunds have not reached the buyers yet.', max(1, $openRefunds), ['count' => $openRefunds])),
            $this->check($event->organization->isVerified(), __('The organization is verified'), __('Its documents are not approved yet.')),
            $this->check($account !== null, __('Payout account on file'), __('Agree with the organizer where to send the money, and say so in the remarks.')),
        ];
    }

    /**
     * @return array{ok: bool, label: string, detail: string|null}
     */
    private function check(bool $ok, string $label, string $problem): array
    {
        return ['ok' => $ok, 'label' => $label, 'detail' => $ok ? null : $problem];
    }
}
