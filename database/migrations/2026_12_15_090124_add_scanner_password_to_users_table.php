<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Scanner logins are shared gate accounts, so the owner can see their
     * password again. It is stored encrypted; only the sign-in hash is used to log in.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('scanner_password')->nullable()->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('scanner_password');
        });
    }
};
