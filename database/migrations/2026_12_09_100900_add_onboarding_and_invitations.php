<?php

use App\Enums\OrganizationRole;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_organization_id')->nullable()->after('locale')
                ->constrained('organizations')->nullOnDelete();
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->timestamp('kyc_submitted_at')->nullable()->after('kyc_status');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            // A subscription stays incomplete until the first payment for the chosen plan.
            $table->enum('status', SubscriptionStatus::values())->default(SubscriptionStatus::Active->value)->change();
        });

        Schema::create('organization_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->enum('role', OrganizationRole::values());
            $table->string('token', 64)->unique()->comment('SHA-256 of the token sent in the invite link');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'accepted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_invitations');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->enum('status', ['active', 'past_due', 'cancelled', 'expired'])->default('active')->change();
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('kyc_submitted_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_organization_id');
        });
    }
};
