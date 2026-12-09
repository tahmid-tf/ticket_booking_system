<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drafts are saved step by step, so where and when may be empty until publishing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->change();
            $table->timestamp('starts_at')->nullable()->change();
            $table->text('review_notes')->nullable()->after('cancellation_reason')->comment('Why a reviewer sent the event back');
            $table->timestamp('submitted_at')->nullable()->after('published_at');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['review_notes', 'submitted_at']);
        });
    }
};
