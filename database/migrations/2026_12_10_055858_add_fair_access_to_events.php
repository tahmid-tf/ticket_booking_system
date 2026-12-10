<?php

use App\Enums\ScanResult;
use App\Enums\TransferPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_per_buyer')->nullable()->after('requires_attendee_names')->comment('Tickets per buyer across all orders');
            $table->boolean('waiting_room')->default(false)->after('max_per_buyer');
            $table->unsignedInteger('waiting_room_rate')->default(200)->after('waiting_room')->comment('People admitted per minute');
            $table->boolean('requires_id_check')->default(false)->after('waiting_room_rate');
            $table->enum('transfer_policy', TransferPolicy::values())->default(TransferPolicy::Allowed->value)->after('requires_id_check');
            $table->boolean('rotating_qr')->default(false)->after('transfer_policy');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->unsignedTinyInteger('transfer_count')->default(0)->after('checked_in_at');
        });

        Schema::table('scan_logs', function (Blueprint $table) {
            $table->enum('result', ScanResult::values())->change();
        });

        Schema::create('waiting_room_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->ulid('token')->unique();
            $table->string('session_id', 100);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('joined_at');
            $table->unsignedInteger('position')->nullable()->comment('Assigned at sales open; random for early arrivals');
            $table->timestamp('admitted_at')->nullable();
            $table->timestamp('expires_at')->nullable()->comment('Admission must be used before this');
            $table->timestamps();

            $table->unique(['event_id', 'session_id']);
            $table->index(['event_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waiting_room_entries');

        Schema::table('scan_logs', function (Blueprint $table) {
            $table->enum('result', ['valid', 'already_used', 'invalid', 'wrong_event', 'void'])->change();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('transfer_count');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['max_per_buyer', 'waiting_room', 'waiting_room_rate', 'requires_id_check', 'transfer_policy', 'rotating_qr']);
        });
    }
};
