<?php

use App\Enums\MessageStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete()->comment('Set when billed to an organizer');
            $table->nullableMorphs('related');
            $table->string('to', 20);
            $table->text('message');
            $table->unsignedSmallInteger('segments')->default(1);
            $table->string('driver', 30);
            $table->string('provider_message_id')->nullable();
            $table->enum('status', MessageStatus::values())->default(MessageStatus::Queued->value);
            $table->unsignedBigInteger('cost')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['to', 'created_at']);
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('related');
            $table->string('to');
            $table->string('subject');
            $table->string('mailable')->nullable();
            $table->string('provider_message_id')->nullable()->index();
            $table->enum('status', MessageStatus::values())->default(MessageStatus::Queued->value);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('sms_logs');
    }
};
