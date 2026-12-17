<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Live QR codes are part of every event. Events that already issued tickets keep
 * the code their buyers hold in emails, texts and PDFs, or those would stop scanning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('rotating_qr')->default(true)->change();
        });

        DB::table('events')
            ->whereNotExists(fn ($query) => $query->from('tickets')->whereColumn('tickets.event_id', 'events.id'))
            ->update(['rotating_qr' => true]);
    }

    /**
     * Events keep their setting: their tickets may already use live codes.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('rotating_qr')->default(false)->change();
        });
    }
};
