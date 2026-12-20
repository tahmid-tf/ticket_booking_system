<?php

namespace App\Support\Payouts;

use App\Enums\FeeMode;
use App\Enums\LedgerEntryType;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Settlement;
use App\Support\Billing\FeeCalculator;
use Illuminate\Support\Collection;

/**
 * Works out an event's payout from the ledger: every entry since the event
 * was last paid out, so nothing is ever paid twice.
 */
class PayoutCalculator
{
    public function __construct(private PayoutLedger $ledger) {}

    /**
     * What the event would pay out right now.
     */
    public function forEvent(Event $event): PayoutBreakdown
    {
        $entries = $this->entries($event->id, $event->organization_id, after: $this->settledUpTo($event));

        return $this->breakdown($entries, $this->ledger->carriedOver($event));
    }

    /**
     * The figures behind a payout already made.
     * Recover the balance carried into this payout from the amount paid
     * minus the event's net. Today's balance may include later settlements.
     */
    public function forSettlement(Settlement $settlement): PayoutBreakdown
    {
        $previous = (int) Settlement::where('event_id', $settlement->event_id)
            ->where('last_ledger_entry_id', '<', $settlement->last_ledger_entry_id)
            ->max('last_ledger_entry_id');

        $entries = $settlement->event_id === null
            ? collect()
            : $this->entries($settlement->event_id, $settlement->organization_id, $previous, $settlement->last_ledger_entry_id);

        $paid = $settlement->payouts()->value('amount');

        return $this->breakdown($entries, $paid === null ? 0 : $paid - $settlement->net);
    }

    public function settledUpTo(Event $event): int
    {
        return (int) Settlement::where('event_id', $event->id)->max('last_ledger_entry_id');
    }

    /**
     * @return Collection<int, LedgerEntry>
     */
    private function entries(int $eventId, int $organizationId, int $after, ?int $upTo = null): Collection
    {
        return LedgerEntry::where('event_id', $eventId)
            ->where('organization_id', $organizationId)
            ->where('id', '>', $after)
            ->when($upTo !== null, fn ($query) => $query->where('id', '<=', $upTo))
            ->orderBy('id')
            ->get();
    }

    /**
     * Use sale entries to find the orders in this settlement. Keep separate lines when
     * buyers paid different prices or received different discounts for the same ticket
     * type.
     *
     * @param  Collection<int, LedgerEntry>  $entries
     */
    private function breakdown(Collection $entries, int $carriedOver): PayoutBreakdown
    {
        $sum = fn (LedgerEntryType $type): int => (int) $entries->where('type', $type)->sum('amount');
        $orderIds = $entries->where('type', LedgerEntryType::Sale)->pluck('order_id')->filter()->unique()->values();

        $items = OrderItem::whereIn('order_id', $orderIds)->with(['order', 'ticketType' => fn ($query) => $query->withTrashed()])->orderBy('id')->get();
        $orders = $items->pluck('order')->unique('id');

        return new PayoutBreakdown(
            orders: $orders->count(),
            tickets: (int) $items->sum('quantity'),
            lines: $items
                ->groupBy(fn (OrderItem $item) => "{$item->ticket_type_id}:{$item->unit_price}:{$item->unit_discount}")
                ->map(fn (Collection $group) => [
                    'name' => $group->first()->ticketType?->name ?? __('Ticket'),
                    'quantity' => (int) $group->sum('quantity'),
                    'unit_price' => $group->first()->unit_price,
                    'discount' => $group->first()->unit_discount,
                    'total' => (int) $group->sum(fn (OrderItem $item) => ($item->unit_price - $item->unit_discount) * $item->quantity),
                ])
                ->values()
                ->all(),
            collected: (int) $orders->sum('total'),
            serviceCharge: (int) $orders->sum('platform_fee'),
            gatewayFee: (int) $orders->sum('gateway_fee'),
            faceValue: (int) $orders->sum('subtotal'),
            discounts: (int) $orders->sum('discount'),
            sales: $sum(LedgerEntryType::Sale),
            absorbedServiceCharge: -$sum(LedgerEntryType::PlatformFee),
            absorbedGatewayFee: -$sum(LedgerEntryType::GatewayFee),
            vat: -$sum(LedgerEntryType::Vat),
            addons: -$sum(LedgerEntryType::Addon),
            refunds: -$sum(LedgerEntryType::Refund),
            adjustments: $sum(LedgerEntryType::Adjustment),
            net: (int) $entries->sum('amount'),
            carriedOver: $carriedOver,
            lastEntryId: (int) $entries->last()?->id,
            feeLines: $this->feeLines($orders),
            vatLines: $this->vatLines($orders),
        );
    }

    /**
     * The fees on every ticket, from the breakdown frozen on its order.
     *
     * @param  Collection<int, Order>  $orders
     * @return list<array{absorbed: bool, quantity: int, price: int, service: int, rounding: int, gateway: int, gateway_bps: int|null}>
     */
    private function feeLines(Collection $orders): array
    {
        return $orders->flatMap(function (Order $order) {
            $priced = $order->fee_snapshot['breakdown'] ?? null;
            $absorbed = ($priced['fee_mode'] ?? null) === FeeMode::Absorb->value;

            return array_map(function (array $line) use ($order, $priced, $absorbed) {
                // What the buyer pays above price + charge + gateway fee is rounding, kept in the charge.
                $service = FeeCalculator::applyBps($line['price'], $priced['rate_bps']) + $priced['per_ticket_fixed'];
                $service = min($service, $priced['per_ticket_cap'] ?? $service, $line['commission_per_ticket']);

                return [
                    'absorbed' => $absorbed,
                    'quantity' => $line['quantity'],
                    'price' => $line['price'],
                    'service' => $service,
                    'rounding' => $line['commission_per_ticket'] - $service,
                    'gateway' => $line['gateway_per_ticket'],
                    'gateway_bps' => $this->gatewayRate($order, $line),
                ];
            }, $priced['lines'] ?? []);
        })->values()->all();
    }

    /**
     * The gateway percentage that gives this ticket's fee, or null when it was not one plain percentage.
     *
     * @param  array<string, mixed>  $line
     */
    private function gatewayRate(Order $order, array $line): ?int
    {
        return collect($order->fee_snapshot['rates']['gateway_rules'] ?? [])
            ->pluck('percent_bps')
            ->first(fn (int $bps) => $bps > 0 && FeeCalculator::applyBps($line['price'], $bps) === $line['gateway_per_ticket']);
    }

    /**
     * Group orders by their saved VAT rate. Keep both the tax calculated on the combined
     * fees and the sum charged per order to explain rounding differences.
     *
     * @param  Collection<int, Order>  $orders
     * @return list<array{bps: int, base: int, exact: int, amount: int}>
     */
    private function vatLines(Collection $orders): array
    {
        return $orders->where('vat', '>', 0)
            ->groupBy(fn (Order $order) => (int) ($order->fee_snapshot['breakdown']['vat_bps'] ?? 0))
            ->reject(fn (Collection $group, int $bps) => $bps === 0)
            ->map(fn (Collection $group, int $bps) => [
                'bps' => $bps,
                'base' => (int) $group->sum('platform_fee'),
                'exact' => FeeCalculator::applyBps((int) $group->sum('platform_fee'), $bps),
                'amount' => (int) $group->sum('vat'),
            ])
            ->values()
            ->all();
    }
}
