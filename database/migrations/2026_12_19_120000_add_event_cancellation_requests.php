<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cancelling an event is a payout request too: the organizer asks with a
 * reason, and an admin sends the ticket money and confirms, or rejects it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->boolean('is_cancellation')->default(false)->after('event_id')->comment('Asks to cancel the event; request_note is the reason buyers see');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('cancellation_requested_at')->nullable()->after('cancelled_at')->comment('Sales stay closed while an admin decides');
        });
    }

    public function down(): void
    {
        Schema::table('payouts', fn (Blueprint $table) => $table->dropColumn('is_cancellation'));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('cancellation_requested_at'));
    }
};
