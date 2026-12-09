<?php

use App\Enums\DiscountType;
use App\Enums\EventStatus;
use App\Enums\EventVisibility;
use App\Enums\FeeMode;
use App\Enums\QuestionType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('city_id')->constrained();
            $table->foreignId('venue_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('seat_map_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained()->comment('Plan in force when published');
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('summary', 300)->nullable();
            $table->text('description')->nullable();
            $table->json('lineup')->nullable();
            $table->json('tags')->nullable();
            $table->enum('status', EventStatus::values())->default(EventStatus::Draft->value);
            $table->enum('visibility', EventVisibility::values())->default(EventVisibility::Public->value);
            $table->boolean('is_online')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('doors_at')->nullable();
            $table->string('timezone', 40)->default('Asia/Dhaka');
            $table->timestamp('sales_start_at')->nullable();
            $table->timestamp('sales_end_at')->nullable();
            $table->enum('fee_mode', FeeMode::values())->default(FeeMode::PassOn->value);
            $table->json('fee_snapshot')->nullable()->comment('Plan rates and tiers captured at publish time');
            $table->unsignedInteger('capacity')->nullable();
            $table->boolean('requires_phone_otp')->default(false);
            $table->boolean('requires_attendee_names')->default(false);
            $table->string('ticket_secret', 64)->comment('Per-event HMAC key for offline ticket verification');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'starts_at', 'city_id']);
            $table->index(['status', 'category_id', 'starts_at']);
            $table->index(['organization_id', 'status']);
            $table->fullText(['title', 'description']);
        });

        Schema::create('event_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable()->comment('e.g. "Day 1"');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedBigInteger('price')->comment('Face value in paisa; 0 = free');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('quantity_sold')->default(0);
            $table->unsignedInteger('quantity_held')->default(0);
            $table->unsignedSmallInteger('min_per_order')->default(1);
            $table->unsignedSmallInteger('max_per_order')->default(10);
            $table->timestamp('sales_start_at')->nullable();
            $table->timestamp('sales_end_at')->nullable();
            $table->boolean('is_seated')->default(false);
            $table->string('price_zone')->nullable()->comment('Seat zone this type sells');
            $table->boolean('is_hidden')->default(false)->comment('Only sold via unlock code');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['event_id', 'sort_order']);
        });

        Schema::create('promo_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->enum('discount_type', DiscountType::values());
            $table->unsignedBigInteger('discount_value')->comment('bps for percent, paisa for fixed');
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->json('ticket_type_ids')->nullable()->comment('Null = all ticket types');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['event_id', 'code']);
        });

        Schema::create('event_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->enum('type', QuestionType::values());
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('per_attendee')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('event_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price')->comment('Snapshot of addon price');
            $table->unsignedBigInteger('total');
            $table->timestamps();

            $table->unique(['event_id', 'addon_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_addons');
        Schema::dropIfExists('event_questions');
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('ticket_types');
        Schema::dropIfExists('event_sessions');
        Schema::dropIfExists('events');
    }
};
