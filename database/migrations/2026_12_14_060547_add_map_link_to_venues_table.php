<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venues', function (Blueprint $table) {
            $table->string('map_place')->nullable()->after('longitude')->comment('Name of the place behind map_url');
            $table->string('map_url', 2048)->nullable()->after('map_place')->comment('Google Maps link the organizer pasted');
        });
    }

    public function down(): void
    {
        Schema::table('venues', function (Blueprint $table) {
            $table->dropColumn(['map_place', 'map_url']);
        });
    }
};
