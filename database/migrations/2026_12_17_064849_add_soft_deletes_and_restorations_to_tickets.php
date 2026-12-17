<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleted tickets are soft deleted so they can be restored. Restorations get
 * their own permanent log, as deletion records cannot be changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->softDeletes();
        });

        // Tickets already deleted (voided and logged) become soft deleted.
        DB::table('tickets')
            ->join('ticket_deletions', 'ticket_deletions.ticket_id', '=', 'tickets.id')
            ->where('tickets.status', 'void')
            ->update(['tickets.deleted_at' => DB::raw('ticket_deletions.created_at')]);

        Schema::create('ticket_restorations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_deletion_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('restored_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('restored_by_name');
            $table->string('reason', 500);
            $table->timestamp('created_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::unprepared("CREATE TRIGGER ticket_restorations_no_update BEFORE UPDATE ON ticket_restorations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ticket restoration records cannot be changed'");
            DB::unprepared("CREATE TRIGGER ticket_restorations_no_delete BEFORE DELETE ON ticket_restorations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ticket restoration records cannot be deleted'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_restorations_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS ticket_restorations_no_delete');
        }

        Schema::dropIfExists('ticket_restorations');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
