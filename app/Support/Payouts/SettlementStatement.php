<?php

namespace App\Support\Payouts;

use App\Enums\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Settlement;

/**
 * Figures for a settlement statement and the VAT invoice for the platform's
 * services in it. The service fee is the commission on the orders settled,
 * whether the buyer or the organizer paid it.
 */
class SettlementStatement
{
    /**
     * @return array{orders: int, tickets: int, service_fee: int, addons: int, vat: int, invoice_total: int, number: string}
     */
    public static function for(Settlement $settlement): array
    {
        $previousLastId = (int) Settlement::where('event_id', $settlement->event_id)
            ->where('last_ledger_entry_id', '<', $settlement->last_ledger_entry_id)
            ->max('last_ledger_entry_id');

        $orderIds = LedgerEntry::where('event_id', $settlement->event_id)
            ->where('organization_id', $settlement->organization_id)
            ->where('type', LedgerEntryType::Sale)
            ->whereBetween('id', [$previousLastId + 1, (int) $settlement->last_ledger_entry_id])
            ->pluck('order_id')
            ->filter();

        $orders = Order::whereKey($orderIds)->withSum('items', 'quantity')->get(['id', 'platform_fee']);
        $serviceFee = (int) $orders->sum('platform_fee');

        return [
            'orders' => $orders->count(),
            'tickets' => (int) $orders->sum('items_sum_quantity'),
            'service_fee' => $serviceFee,
            'addons' => $settlement->addons,
            'vat' => $settlement->vat,
            'invoice_total' => $serviceFee + $settlement->addons + $settlement->vat,
            'number' => 'ST-'.$settlement->created_at->format('Y').'-'.str_pad((string) $settlement->id, 6, '0', STR_PAD_LEFT),
        ];
    }
}
