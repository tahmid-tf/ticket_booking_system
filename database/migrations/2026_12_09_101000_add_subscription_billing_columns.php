<?php

use App\Enums\PaymentGateway;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('scheduled_plan_id')->nullable()->after('plan_id')
                ->comment('Plan that replaces this one at the end of the period (downgrades)')
                ->constrained('plans')->nullOnDelete();
        });

        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->foreignId('plan_id')->after('organization_id')->constrained();
            $table->string('description')->after('plan_id');
            $table->unsignedBigInteger('credit')->default(0)->after('subtotal')->comment('Unused time on the previous plan, already deducted from subtotal');
            $table->timestamp('due_at')->nullable()->after('period_end');
            $table->enum('gateway', PaymentGateway::values())->nullable()->after('status');
            $table->string('gateway_reference')->nullable()->after('gateway')->comment('Gateway checkout/session id');
            $table->string('gateway_txn_id')->nullable()->after('gateway_reference');

            $table->unique(['gateway', 'gateway_txn_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('subscription_invoices', function (Blueprint $table) {
            $table->dropUnique(['gateway', 'gateway_txn_id']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['description', 'credit', 'due_at', 'gateway', 'gateway_reference', 'gateway_txn_id']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scheduled_plan_id');
        });
    }
};
