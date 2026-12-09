<?php

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Enums\PayoutAccountType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->text('bio')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('website')->nullable();
            $table->string('trade_licence')->nullable();
            $table->string('tin')->nullable();
            $table->string('bin')->nullable();
            $table->enum('kyc_status', KycStatus::values())->default(KycStatus::Pending->value)->index();
            $table->text('kyc_notes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('organization_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('role', OrganizationRole::values());
            $table->timestamps();

            $table->unique(['organization_id', 'user_id']);
        });

        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->enum('type', PayoutAccountType::values());
            $table->string('account_name');
            $table->text('details')->comment('Encrypted JSON: bank name, branch, routing, account number or wallet number');
            $table->string('display_hint', 32)->comment('Masked, e.g. "DBBL ••••4821"');
            $table->boolean('is_default')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_accounts');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('organizations');
    }
};
