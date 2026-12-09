<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\TicketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_holds', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id', 100)->index();
            $table->unsignedSmallInteger('quantity');
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->unique(['event_id', 'seat_id'], 'holds_one_per_seat');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('reference', 12)->unique()->comment('Short human code shown to buyers, e.g. A7K2Q9');
            $table->foreignId('event_id')->constrained();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('buyer_name');
            $table->string('buyer_email')->nullable();
            $table->string('buyer_phone', 20);
            $table->enum('status', OrderStatus::values())->default(OrderStatus::Pending->value);
            $table->unsignedBigInteger('subtotal')->comment('Face value of tickets');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('platform_fee')->default(0);
            $table->unsignedBigInteger('gateway_fee')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total')->comment('Amount the buyer pays');
            $table->unsignedBigInteger('organizer_net')->comment('Credited to the organizer ledger');
            $table->json('fee_snapshot')->comment('FeeBreakdown at purchase time; never recalculated');
            $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('gateway', PaymentGateway::values())->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->string('locale', 5)->default('en');
            $table->ipAddress('ip_address')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['event_id', 'status']);
            $table->index(['organization_id', 'status', 'paid_at']);
            $table->index('buyer_phone');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_type_id')->constrained();
            $table->foreignId('seat_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('unit_price')->comment('Face value');
            $table->unsignedBigInteger('unit_fee')->default(0)->comment('Platform + gateway fee per ticket charged to buyer');
            $table->unsignedBigInteger('unit_discount')->default(0);
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('gateway', PaymentGateway::values());
            $table->string('method')->nullable()->comment('bkash, nagad, card_international, ...');
            $table->string('gateway_txn_id')->nullable();
            $table->string('gateway_payment_id')->nullable()->comment('Gateway session/payment id before completion');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3)->default('BDT');
            $table->enum('status', PaymentStatus::values())->default(PaymentStatus::Initiated->value);
            $table->json('payload')->nullable()->comment('Raw verified gateway response');
            $table->string('failure_reason')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_txn_id']);
            $table->index(['gateway', 'gateway_payment_id']);
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->enum('gateway', PaymentGateway::values());
            $table->string('event_id')->comment('Gateway event id; dedupe key');
            $table->string('type')->nullable();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'event_id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->boolean('includes_fees')->default(false);
            $table->string('reason');
            $table->enum('status', RefundStatus::values())->default(RefundStatus::Pending->value);
            $table->string('gateway_refund_id')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique()->comment('Encoded in the QR payload');
            $table->string('short_code', 12)->unique()->comment('12-digit Code128 barcode value');
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained();
            $table->foreignId('ticket_type_id')->constrained();
            // Restrict (not set null): MySQL forbids SET NULL on a column used by a stored generated column,
            // and a seat with live tickets must never be deleted anyway.
            $table->foreignId('seat_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('holder_name')->nullable();
            $table->string('holder_phone', 20)->nullable();
            $table->string('holder_email')->nullable();
            $table->enum('status', TicketStatus::values())->default(TicketStatus::Valid->value);
            $table->string('signature', 64)->comment('HMAC of ulid with the event ticket_secret');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();

            // A seat can belong to only one live (valid or used) ticket per event.
            $table->unsignedBigInteger('active_seat_id')->nullable()
                ->storedAs("CASE WHEN `status` IN ('valid', 'used') THEN `seat_id` END");
            $table->unique(['event_id', 'active_seat_id'], 'tickets_one_live_ticket_per_seat');
            $table->index(['event_id', 'status']);
            $table->index('holder_phone');
        });

        Schema::create('ticket_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('to_ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('to_name');
            $table->string('to_phone', 20)->nullable();
            $table->string('to_email')->nullable();
            $table->timestamps();
        });

        Schema::create('attendee_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('event_question_id')->constrained()->cascadeOnDelete();
            $table->text('answer');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendee_answers');
        Schema::dropIfExists('ticket_transfers');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('inventory_holds');
    }
};
