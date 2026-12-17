<?php

namespace Tests\Feature\Admin;

use App\Enums\RefundStatus;
use App\Filament\Resources\Refunds\Pages\ManageRefunds;
use App\Models\Order;
use App\Support\Checkout\Refunds;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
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
        config(['features.admin_money' => true]);

        $this->order = $this->buyThroughSandbox($this->onSaleEvent(), 2);
        auth()->logout();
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
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin.refund.sent', 'organization_id' => $this->order->organization_id]);
    }
}
