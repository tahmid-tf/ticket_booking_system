<?php

namespace Tests\Feature\Models;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_order_gets_an_unambiguous_reference_and_idempotency_key(): void
    {
        $order = Order::factory()->create();

        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $order->reference);
        $this->assertNotEmpty($order->idempotency_key);
    }

    public function test_reusing_an_idempotency_key_is_rejected(): void
    {
        Order::factory()->create(['idempotency_key' => 'checkout-abc']);

        $this->expectException(UniqueConstraintViolationException::class);

        Order::factory()->create(['idempotency_key' => 'checkout-abc']);
    }

    public function test_paid_scope_includes_partially_refunded_orders(): void
    {
        $paid = Order::factory()->paid()->create();
        $partial = Order::factory()->create(['status' => OrderStatus::PartiallyRefunded]);
        Order::factory()->create(['status' => OrderStatus::Pending]);
        Order::factory()->create(['status' => OrderStatus::Refunded]);

        $ids = Order::paid()->orderBy('id')->pluck('id')->all();

        $this->assertSame([$paid->id, $partial->id], $ids);
    }
}
