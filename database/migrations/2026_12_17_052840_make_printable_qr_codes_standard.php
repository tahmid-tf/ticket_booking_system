<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tickets carry a fixed QR code that can be printed. Every event switches over,
 * including ones that already issued live codes: scanners still accept a genuine
 * live code for a fixed-code event, and those buyers' ticket pages and PDFs now
 * show the printable code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('rotating_qr')->default(false)->change();
        });

        DB::table('events')->update(['rotating_qr' => false]);
    }

    /**
     * Events keep their setting: their buyers may have printed fixed codes.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('rotating_qr')->default(true)->change();
        });
    }
};
