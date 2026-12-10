<?php

use App\Enums\MessageStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * A settlement covers an event's ledger entries up to an entry id, so a
         * refund booked after it lands in a follow-up settlement and the
         * append-only ledger never needs updating.
         */
        Schema::table('settlements', function (Blueprint $table) {
            $table->foreignId('last_ledger_entry_id')->nullable()->after('event_id')->constrained('ledger_entries')->nullOnDelete();
            $table->index(['event_id', 'last_ledger_entry_id']);
        });

        Schema::table('payouts', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->after('payout_account_id')->constrained('users')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->after('requested_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('attendee_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel')->comment('email or sms');
            $table->string('audience')->comment('all, not_checked_in, checked_in');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->unsignedInteger('recipients');
            $table->unsignedInteger('segments')->default(0)->comment('SMS parts per message');
            $table->unsignedInteger('free_messages')->default(0)->comment('Covered by the plan allowance');
            $table->unsignedBigInteger('cost')->default(0)->comment('Paisa, before VAT');
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->enum('status', MessageStatus::values())->default(MessageStatus::Queued->value);
            $table->timestamps();

            $table->index(['organization_id', 'channel', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendee_messages');

        Schema::table('payouts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('processed_by');
            $table->dropConstrainedForeignId('requested_by');
        });

        Schema::table('settlements', function (Blueprint $table) {
            $table->dropIndex(['event_id', 'last_ledger_entry_id']);
            $table->dropConstrainedForeignId('last_ledger_entry_id');
        });
    }
};
