<?php

use App\Enums\ScanResult;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('ticket_type_ids')->nullable()->comment('Null = all ticket types may enter here');
            $table->timestamps();
        });

        Schema::create('scanner_devices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('platform')->nullable()->comment('pwa, android, ios, handheld');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique()->comment('Generated on the device so offline retries are idempotent');
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('scanner_device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('scanned_code')->comment('Raw value read: QR payload or short code');
            $table->enum('result', ScanResult::values());
            $table->boolean('was_offline')->default(false);
            $table->timestamp('scanned_at')->comment('Device clock at scan time');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'scanned_at']);
            $table->index(['ticket_id', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_logs');
        Schema::dropIfExists('scanner_devices');
        Schema::dropIfExists('gates');
    }
};
