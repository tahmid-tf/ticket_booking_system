<?php

use App\Enums\PayoutStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A payout now belongs to one finished event: the organizer requests it (or an
 * admin sends it without a request), and an admin pays it with a transaction
 * copy or rejects it with remarks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->after('organization_id')->constrained()->nullOnDelete();
            $table->text('request_note')->nullable()->after('status')->comment('From the organizer, with the request');
            $table->text('remarks')->nullable()->after('request_note')->comment('From the admin, with the payment or rejection');
            $table->timestamp('rejected_at')->nullable()->after('paid_at');
            $table->foreignId('payout_account_id')->nullable()->change();
            $table->enum('status', PayoutStatus::values())->default(PayoutStatus::Pending->value)->change();
            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropForeign(['event_id']);
            $table->dropIndex(['event_id', 'status']);
            $table->dropColumn(['event_id', 'request_note', 'remarks', 'rejected_at']);
        });
    }
};
