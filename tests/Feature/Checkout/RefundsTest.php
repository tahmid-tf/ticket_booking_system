<?php

namespace Tests\Feature\Checkout;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use App\Events\EventCancelled;
use App\Models\LedgerEntry;
use App\Models\Refund;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Refunds;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefundsTest extends TestCase
{
    use BuildsCheckouts, RefreshDatabase;

    public function test_cancelling_an_event_refunds_buyers_in_full_and_closes_open_checkouts(): void
    {
        $event = $this->onSaleEvent();
        $ticketType = $event->ticketTypes->first();
        $paid = $this->buyThroughSandbox($event, 2);
        $this->flushSession();
        $this->holdTickets($event, [$ticketType->id => 1]);
        $pending = $this->latestOrder();

        EventCancelled::dispatch($event, null);

        $paid->refresh();
        $this->assertSame(OrderStatus::Refunded, $paid->status);
        $this->assertSame($paid->total, Refund::where('order_id', $paid->id)->sole()->amount);
        $this->assertTrue(Refund::where('order_id', $paid->id)->sole()->includes_fees);
        $this->assertSame(2, $paid->tickets()->where('status', TicketStatus::Void)->count());
        $this->assertSame(0, (int) LedgerEntry::where('order_id', $paid->id)->sum('amount'));
        $this->assertSame(OrderStatus::Cancelled, $pending->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->quantity_sold);
        $this->assertSame(0, $ticketType->fresh()->quantity_held);
    }

    public function test_partial_refund_keeps_the_tickets_and_debits_the_organizer(): void
    {
        $order = $this->buyThroughSandbox($this->onSaleEvent(), 2);

        $refund = app(Refunds::class)->refundOrder($order, 'Late start', amount: 10_000);

        $order->refresh();
        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame(OrderStatus::PartiallyRefunded, $order->status);
        $this->assertSame(2, $order->tickets()->where('status', TicketStatus::Valid)->count());
        $this->assertSame(-10_000, LedgerEntry::where('order_id', $order->id)->where('type', LedgerEntryType::Refund)->value('amount'));
    }

    public function test_refunding_more_than_was_paid_is_refused(): void
    {
        $order = $this->buyThroughSandbox($this->onSaleEvent());

        $this->expectException(CheckoutException::class);

        app(Refunds::class)->refundOrder($order, 'Too much', amount: $order->total + 1);
    }

    public function test_eps_refunds_wait_for_manual_processing_but_void_the_tickets(): void
    {
        config(['services.payments.drivers.eps' => 'eps', 'services.eps' => ['base_url' => 'https://eps.test', 'merchant_id' => 'm', 'store_id' => 's', 'username' => 'u', 'password' => 'p', 'hash_key' => 'k']]);
        $order = $this->buyThroughSandbox($this->onSaleEvent());
        $order->payments()->update(['gateway' => 'eps']);

        $refund = app(Refunds::class)->refundOrder($order, 'Buyer request');

        $this->assertSame(RefundStatus::Pending, $refund->status);
        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame(TicketStatus::Void, $order->tickets()->sole()->status);
    }
}
