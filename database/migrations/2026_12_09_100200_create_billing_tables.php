<?php

use App\Enums\AddonPricing;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money columns are BIGINT UNSIGNED paisa; rates are basis points (bps, 1% = 100).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('monthly_price')->default(0);
            $table->unsignedBigInteger('per_event_price')->nullable()->comment('Set for pay-per-event plans');
            $table->unsignedSmallInteger('commission_bps');
            $table->unsignedBigInteger('per_ticket_fixed')->default(0);
            $table->unsignedBigInteger('per_ticket_cap')->nullable();
            $table->unsignedTinyInteger('payout_delay_days')->default(5);
            $table->json('features')->comment('Feature flags and limits, e.g. {"seat_maps":true,"team_members":3,"sms_included":500}');
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('plan_commission_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_attendees');
            $table->unsignedInteger('max_attendees')->nullable()->comment('Null = no upper bound');
            $table->unsignedSmallInteger('commission_bps');
            $table->timestamps();

            $table->unique(['plan_id', 'min_attendees']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->enum('status', SubscriptionStatus::values())->default(SubscriptionStatus::Active->value);
            $table->timestamp('current_period_start');
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->enum('gateway', PaymentGateway::values())->nullable();
            $table->string('gateway_reference')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('number')->unique();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('vat');
            $table->unsignedBigInteger('total');
            $table->enum('status', InvoiceStatus::values())->default(InvoiceStatus::Open->value);
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('pricing', AddonPricing::values());
            $table->unsignedBigInteger('price');
            $table->string('unit_label')->nullable()->comment('e.g. "message", "scanner"');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('gateway_fee_rules', function (Blueprint $table) {
            $table->id();
            $table->enum('gateway', PaymentGateway::values());
            $table->string('method')->comment('e.g. bkash, nagad, rocket, bank, card_local, card_international');
            $table->unsignedSmallInteger('percent_bps');
            $table->unsignedBigInteger('fixed')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['gateway', 'method']);
        });

        Schema::create('tax_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code')->comment('e.g. vat; one row per rate change');
            $table->string('name');
            $table->unsignedSmallInteger('rate_bps');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['code', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rules');
        Schema::dropIfExists('gateway_fee_rules');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_commission_tiers');
        Schema::dropIfExists('plans');
    }
};
