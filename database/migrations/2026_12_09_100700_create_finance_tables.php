<?php

use App\Enums\LedgerEntryType;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->unsignedBigInteger('gross');
            $table->unsignedBigInteger('platform_fee');
            $table->unsignedBigInteger('gateway_fee');
            $table->unsignedBigInteger('vat');
            $table->unsignedBigInteger('addons');
            $table->unsignedBigInteger('refunds');
            $table->bigInteger('adjustments')->default(0);
            $table->bigInteger('net');
            $table->enum('status', SettlementStatus::values())->default(SettlementStatus::Pending->value);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('settlement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payout_account_id')->constrained();
            $table->unsignedBigInteger('amount');
            $table->enum('status', PayoutStatus::values())->default(PayoutStatus::Pending->value);
            $table->string('reference')->nullable()->comment('Bank or wallet transaction reference');
            $table->text('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        /*
         * Append-only organizer ledger. Positive amounts credit the organizer,
         * negative amounts debit. balance_after is the running balance.
         */
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payout_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('settlement_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', LedgerEntryType::values());
            $table->bigInteger('amount');
            $table->bigInteger('balance_after');
            $table->string('description')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'id']);
            $table->index(['event_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('settlements');
    }
};
