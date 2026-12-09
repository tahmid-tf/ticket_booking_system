<?php

namespace Tests\Feature\Models;

use App\Enums\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_gateway_transaction_id_can_be_recorded_only_once_per_gateway(): void
    {
        $order = Order::factory()->create();
        Payment::create(['order_id' => $order->id, 'gateway' => PaymentGateway::Bkash, 'gateway_txn_id' => 'TRX123', 'amount' => 1000]);

        $this->expectException(UniqueConstraintViolationException::class);

        Payment::create(['order_id' => $order->id, 'gateway' => PaymentGateway::Bkash, 'gateway_txn_id' => 'TRX123', 'amount' => 1000]);
    }

    public function test_the_same_transaction_id_is_allowed_on_different_gateways(): void
    {
        $order = Order::factory()->create();
        Payment::create(['order_id' => $order->id, 'gateway' => PaymentGateway::Bkash, 'gateway_txn_id' => 'TRX123', 'amount' => 1000]);

        $eps = Payment::create(['order_id' => $order->id, 'gateway' => PaymentGateway::Eps, 'gateway_txn_id' => 'TRX123', 'amount' => 1000]);

        $this->assertModelExists($eps);
    }
}
