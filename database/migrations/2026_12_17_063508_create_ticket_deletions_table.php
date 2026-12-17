<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A permanent record of every ticket an organizer deleted, and why. Rows keep
 * a copy of the details they describe, so they read the same after the ticket,
 * order or team member changes. Database triggers refuse edits and deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_deletions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('deleted_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deleted_by_name');
            $table->string('event_title');
            $table->string('order_reference', 12);
            $table->string('ticket_number');
            $table->string('ticket_type')->nullable();
            $table->string('seat')->nullable();
            $table->string('holder_name')->nullable();
            $table->string('holder_phone', 20)->nullable();
            $table->string('holder_email')->nullable();
            $table->string('reason', 500);
            $table->timestamp('created_at');

            $table->index(['organization_id', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER ticket_deletions_no_update BEFORE UPDATE ON ticket_deletions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ticket deletion records cannot be changed'");
            DB::unprepared("CREATE TRIGGER ticket_deletions_no_delete BEFORE DELETE ON ticket_deletions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ticket deletion records cannot be deleted'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_deletions_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_deletions_no_delete');
        }

        Schema::dropIfExists('ticket_deletions');
    }
};
