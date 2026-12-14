<?php

use App\Support\Discovery\EventCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every plan charges ৳50 per paid ticket, and every payment method 2.5%.
 * Published events keep the rates in their fee_snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('plans')->update(['commission_bps' => 0, 'per_ticket_fixed' => 5000, 'per_ticket_cap' => null]);
            DB::table('plan_commission_tiers')->update(['commission_bps' => 0]);
            DB::table('gateway_fee_rules')->where('method', '!=', 'free')->update(['percent_bps' => 250, 'fixed' => 0]);
        });

        // Listings cache their prices.
        EventCatalog::flush();
    }

    /**
     * The earlier rates were editable in admin, so they cannot be restored from here.
     */
    public function down(): void {}
};
