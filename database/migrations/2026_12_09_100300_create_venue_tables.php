<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained();
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete()->comment('Null = shared/public venue');
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('address');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('seat_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venue_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('version')->default(1);
            $table->json('layout')->comment('Designer canvas: stage, sections, shapes (source of truth for rendering)');
            $table->unsignedInteger('seat_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['venue_id', 'name', 'version']);
        });

        Schema::create('seat_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_map_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('price_zone')->comment('Matches ticket_types.price_zone');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('seat_section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_map_id')->constrained()->cascadeOnDelete();
            $table->string('row', 8);
            $table->string('number', 8);
            $table->string('label', 24)->comment('Shown to buyers, e.g. "E12"');
            $table->decimal('x', 8, 2);
            $table->decimal('y', 8, 2);
            $table->string('price_zone');
            $table->boolean('is_accessible')->default(false);
            $table->boolean('is_blocked')->default(false)->comment('Killed/held seats never sold');
            $table->timestamps();

            $table->unique(['seat_map_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seats');
        Schema::dropIfExists('seat_sections');
        Schema::dropIfExists('seat_maps');
        Schema::dropIfExists('venues');
    }
};
