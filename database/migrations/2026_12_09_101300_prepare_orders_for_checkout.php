<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pending order is the cart: holds belong to it, and checkout answers wait
 * on it until payment issues the tickets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_holds', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('event_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->json('checkout_data')->nullable()->after('fee_snapshot')->comment('Attendee names and question answers until tickets are issued');
            $table->string('failure_reason')->nullable()->after('checkout_data');
            // Guests give their details after the tickets are held.
            $table->string('buyer_name')->nullable()->change();
            $table->string('buyer_phone', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['checkout_data', 'failure_reason']);
            $table->string('buyer_name')->nullable(false)->change();
            $table->string('buyer_phone', 20)->nullable(false)->change();
        });

        Schema::table('inventory_holds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
