<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('entered_by_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete()->comment('Organizer team member who added this order by hand (custom entry)');
            $table->string('remarks', 500)->nullable()->after('entered_by_id')->comment('Organizer note on a custom entry');
            $table->timestamp('entered_at')->nullable()->after('remarks')->comment('Set for custom entries; survives the entering user being deleted');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('entered_by_id');
            $table->dropColumn(['remarks', 'entered_at']);
        });
    }
};
