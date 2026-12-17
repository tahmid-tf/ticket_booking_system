<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fees a platform admin sets for one organization. Null means the platform
     * default (config/fees.php): a flat service charge per ticket and a gateway
     * percentage on the ticket price.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('service_charge')->nullable()->after('verified_at')->comment('paisa per ticket');
            $table->unsignedSmallInteger('gateway_fee_bps')->nullable()->after('service_charge');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['service_charge', 'gateway_fee_bps']);
        });
    }
};
