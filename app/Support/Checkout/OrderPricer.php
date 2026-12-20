<?php

namespace App\Support\Checkout;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PromoCode;
use App\Support\Billing\TicketLine;
use App\Support\Events\EventPricing;
use Illuminate\Support\Facades\DB;

/**
 * Prices a pending order with the event's fee rules and an optional promo code,
 * and snapshots the breakdown onto the order (later rule changes never touch it).
 */
class OrderPricer
{
    public function __construct(private EventPricing $pricing) {}

    /**
     * Discounts and fee lines match order items by position. Keep one line
     * per item, even when several seats share the same ticket type.
     */
    public function price(Order $order, ?PromoCode $promo = null): Order
    {
        $event = $order->event()->with(['plan.commissionTiers', 'ticketTypes' => fn ($query) => $query->where('is_hidden', false)])->firstOrFail();
        $items = $order->items()->with('ticketType')->orderBy('id')->get();

        $discounts = $items->map(fn (OrderItem $item) => $promo !== null && $this->promoCovers($promo, $item) ? $promo->discountFor($item->unit_price) : 0);
        $lines = $items->values()->map(fn (OrderItem $item, int $index) => new TicketLine($item->ticketType->name, $item->unit_price - $discounts[$index], $item->quantity))->all();
        $breakdown = $this->pricing->breakdown($event, $lines);

        DB::transaction(function () use ($order, $items, $discounts, $breakdown, $event, $promo) {
            $subtotal = 0;
            $discount = 0;
            $total = 0;

            foreach ($items->values() as $index => $item) {
                $netPrice = $item->unit_price - $discounts[$index];
                $buyerPrice = $breakdown?->lines[$index]->buyerPrice ?? $netPrice;

                $item->update([
                    'unit_discount' => $discounts[$index],
                    'unit_fee' => $buyerPrice - $netPrice,
                    'total' => $buyerPrice * $item->quantity,
                ]);

                $subtotal += $item->unit_price * $item->quantity;
                $discount += $discounts[$index] * $item->quantity;
                $total += $buyerPrice * $item->quantity;
            }

            $order->update([
                'subtotal' => $subtotal,
                'discount' => $discount,
                'platform_fee' => $breakdown->commission ?? 0,
                'gateway_fee' => $breakdown->gatewayFee ?? 0,
                'vat' => $breakdown->vat ?? 0,
                'total' => $total,
                'organizer_net' => $breakdown->payout ?? ($subtotal - $discount),
                'promo_code_id' => $promo?->id,
                'fee_snapshot' => [
                    'fee_mode' => $event->fee_mode->value,
                    'rates' => $event->fee_snapshot,
                    'breakdown' => $breakdown?->toArray(),
                ],
            ]);
        });

        return $order->refresh();
    }

    /**
     * A usable promo code of this order's event, matched case-insensitively.
     */
    public function findPromo(Order $order, string $code): ?PromoCode
    {
        $promo = PromoCode::where('event_id', $order->event_id)->where('code', mb_strtoupper(trim($code)))->first();

        return $promo?->isUsable() ? $promo : null;
    }

    private function promoCovers(PromoCode $promo, OrderItem $item): bool
    {
        return $promo->ticket_type_ids === null || $promo->ticket_type_ids === [] || in_array($item->ticket_type_id, array_map('intval', $promo->ticket_type_ids), true);
    }
}
