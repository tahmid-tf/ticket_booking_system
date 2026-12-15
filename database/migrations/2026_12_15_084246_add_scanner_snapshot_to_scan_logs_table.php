<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A scanner account is shared by whoever works the gate that day, so each scan
 * keeps the name and phone the account had at that moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->string('scanner_name')->nullable()->after('user_id');
            $table->string('scanner_phone', 20)->nullable()->after('scanner_name');
        });

        DB::table('scan_logs')
            ->join('users', 'users.id', '=', 'scan_logs.user_id')
            ->update([
                'scan_logs.scanner_name' => DB::raw('users.name'),
                'scan_logs.scanner_phone' => DB::raw('users.phone'),
            ]);
    }

    public function down(): void
    {
        Schema::table('scan_logs', function (Blueprint $table) {
            $table->dropColumn(['scanner_name', 'scanner_phone']);
        });
    }
};
