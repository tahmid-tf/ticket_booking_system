<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Refunds\Pages\ManageRefunds;
use App\Models\Order;
use App\Support\Checkout\Refunds;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Checkout\BuildsCheckouts;
use Tests\TestCase;

class OrderRefundsTest extends TestCase
{
    use BuildsCheckouts, CreatesStaff, RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->order = $this->buyThroughSandbox($this->onSaleEvent(), 2);
        auth()->logout();
    }

    public function test_finance_refunds_an_order_with_a_reason(): void
    {
        $staff = $this->signInAsStaff('finance');

        Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
            ->callAction('refund', ['type' => 'full', 'include_fees' => true, 'reason' => 'Duplicate purchase']);

        $this->assertSame(OrderStatus::Refunded, $this->order->fresh()->status);
        $this->assertSame($staff->id, $this->order->refunds()->sole()->requested_by);
        $this->assertSame('order_refunded', Activity::where('causer_id', $staff->id)->sole()->description);
    }

    public function test_a_refund_without_a_reason_is_refused(): void
    {
        $this->signInAsStaff('finance');

        Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
            ->callAction('refund', ['type' => 'full', 'reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        $this->assertSame(0, $this->order->refunds()->count());
    }

    public function test_support_can_look_up_an_order_but_not_refund_it(): void
    {
        $this->signInAsStaff('support');

        Livewire::test(ViewOrder::class, ['record' => $this->order->getRouteKey()])
            ->assertSee($this->order->reference)
            ->assertActionHidden('refund');
    }

    public function test_finance_marks_a_manual_refund_as_sent(): void
    {
        config(['services.payments.drivers.eps' => 'eps', 'services.eps' => ['base_url' => 'https://eps.test', 'merchant_id' => 'm', 'store_id' => 's', 'username' => 'u', 'password' => 'p', 'hash_key' => 'k']]);
        $this->order->payments()->update(['gateway' => 'eps']);
        $refund = app(Refunds::class)->refundOrder($this->order, 'Buyer request');
        $this->signInAsStaff('finance');

        Livewire::test(ManageRefunds::class)
            ->callAction(TestAction::make('mark_refunded')->table($refund), ['reference' => 'EPS-REF-9']);

        $refund->refresh();
        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame('EPS-REF-9', $refund->gateway_refund_id);
    }
}
