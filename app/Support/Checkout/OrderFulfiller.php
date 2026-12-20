<?php

namespace App\Support\Checkout;

use App\Enums\EventStatus;
use App\Enums\FeeMode;
use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\TicketStatus;
use App\Events\OrderPaid;
use App\Models\AttendeeAnswer;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\PromoCode;
use App\Models\Ticket;

/**
 * Issues tickets for a paid order and books the sale on the organizer's ledger.
 * Runs inside the payment transaction with the order row locked.
 */
class OrderFulfiller
{
    public function __construct(private Inventory $inventory) {}

    /**
     * Returns false when the order's stock was lost (hold expired and resold)
     * or the event is being cancelled; the caller then refunds the payment.
     */
    public function fulfil(Order $order): bool
    {
        if ($this->isBeingCancelled($order)) {
            $this->inventory->release($order, OrderStatus::Cancelled, 'event_cancelled');

            return false;
        }

        if (! $this->inventory->convertToSale($order)) {
            return false;
        }

        $this->issueTickets($order);

        $order->update(['status' => OrderStatus::Paid, 'paid_at' => now(), 'expires_at' => null, 'failure_reason' => null]);

        if ($order->promo_code_id !== null) {
            PromoCode::whereKey($order->promo_code_id)->increment('uses');
        }

        $this->recordSale($order);

        OrderPaid::dispatch($order);

        return true;
    }

    /**
     * Wait for any cancellation holding the organization lock. Once the cancellation amount
     * is calculated, a new sale would change what buyers are owed.
     */
    private function isBeingCancelled(Order $order): bool
    {
        Organization::withTrashed()->whereKey($order->organization_id)->lockForUpdate()->first();
        $event = Event::withTrashed()->whereKey($order->event_id)->sharedLock()->firstOrFail();

        return $event->status === EventStatus::Cancelled || $event->cancellation_requested_at !== null;
    }

    /**
     * Checkout stores names and answers by ticket position across the whole
     * order. A line with three tickets consumes three consecutive positions.
     */
    private function issueTickets(Order $order): void
    {
        $event = $order->event;
        $attendees = $order->checkout_data['attendees'] ?? [];
        $answers = $order->checkout_data['answers'] ?? [];
        $position = 0;

        foreach ($order->items()->orderBy('id')->get() as $item) {
            /** @var OrderItem $item */
            for ($i = 0; $i < $item->quantity; $i++, $position++) {
                $ulid = (new Ticket)->newUniqueId();

                $ticket = Ticket::create([
                    'ulid' => $ulid,
                    'order_id' => $order->id,
                    'order_item_id' => $item->id,
                    'event_id' => $event->id,
                    'ticket_type_id' => $item->ticket_type_id,
                    'seat_id' => $item->seat_id,
                    'holder_name' => filled($attendees[$position] ?? null) ? $attendees[$position] : $order->buyer_name,
                    'holder_phone' => $order->buyer_phone,
                    'holder_email' => $order->buyer_email,
                    'status' => TicketStatus::Valid,
                    'signature' => Ticket::sign($ulid, $event->ticket_secret),
                ]);

                foreach ($answers['attendees'][$position] ?? [] as $questionId => $answer) {
                    AttendeeAnswer::create(['order_id' => $order->id, 'ticket_id' => $ticket->id, 'event_question_id' => $questionId, 'answer' => $this->answerText($answer)]);
                }
            }
        }

        foreach ($answers['order'] ?? [] as $questionId => $answer) {
            AttendeeAnswer::create(['order_id' => $order->id, 'ticket_id' => null, 'event_question_id' => $questionId, 'answer' => $this->answerText($answer)]);
        }
    }

    /**
     * Ledger entries add up to the order's organizer_net: the ticket revenue,
     * less platform and gateway fees when the organizer absorbs them, less VAT on fees.
     */
    private function recordSale(Order $order): void
    {
        $organization = $order->organization;
        $attributes = ['event_id' => $order->event_id, 'order_id' => $order->id];
        $revenue = $order->subtotal - $order->discount;

        if ($revenue > 0) {
            LedgerEntry::record($organization, LedgerEntryType::Sale, $revenue, $attributes + ['description' => __('Order :reference', ['reference' => $order->reference])]);
        }

        if (($order->fee_snapshot['fee_mode'] ?? null) === FeeMode::Absorb->value) {
            if ($order->platform_fee > 0) {
                LedgerEntry::record($organization, LedgerEntryType::PlatformFee, -$order->platform_fee, $attributes);
            }

            if ($order->gateway_fee > 0) {
                LedgerEntry::record($organization, LedgerEntryType::GatewayFee, -$order->gateway_fee, $attributes);
            }
        }

        if ($order->vat > 0) {
            LedgerEntry::record($organization, LedgerEntryType::Vat, -$order->vat, $attributes);
        }
    }

    private function answerText(mixed $answer): string
    {
        return is_bool($answer) ? ($answer ? 'yes' : 'no') : (string) $answer;
    }
}
