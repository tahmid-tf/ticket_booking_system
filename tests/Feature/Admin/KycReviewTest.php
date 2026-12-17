<?php

namespace Tests\Feature\Admin;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Filament\Resources\Organizations\Pages\ListOrganizations;
use App\Models\Organization;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class KycReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviewer_approves_a_submitted_organization(): void
    {
        $reviewer = $this->reviewer('support');
        $organization = Organization::factory()->create(['kyc_submitted_at' => now()]);

        $this->actingAs($reviewer);
        Livewire::test(ListOrganizations::class)->callAction(TestAction::make('approveKyc')->table($organization));

        $organization->refresh();
        $this->assertSame(KycStatus::Verified, $organization->kyc_status);
        $this->assertNotNull($organization->verified_at);
        $this->assertSame(1, Activity::where('description', 'kyc_approved')->count());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'audit', 'description' => 'admin.kyc.approve', 'organization_id' => $organization->id]);
    }

    public function test_rejection_requires_a_reason_that_the_organizer_sees(): void
    {
        $this->actingAs($this->reviewer('admin'));
        $organization = Organization::factory()->create(['kyc_submitted_at' => now()]);

        Livewire::test(ListOrganizations::class)
            ->callAction(TestAction::make('rejectKyc')->table($organization), ['reason' => ''])
            ->assertHasFormErrors(['reason' => 'required']);
        $this->assertSame(KycStatus::Pending, $organization->fresh()->kyc_status);

        Livewire::test(ListOrganizations::class)
            ->callAction(TestAction::make('rejectKyc')->table($organization), ['reason' => 'Trade licence is expired.']);

        $organization->refresh();
        $this->assertSame(KycStatus::Rejected, $organization->kyc_status);
        $this->assertSame('Trade licence is expired.', $organization->kyc_notes);
    }

    public function test_reviewers_can_open_kyc_documents(): void
    {
        Storage::fake('local');
        $organization = Organization::factory()->create();
        $organization->addMedia(UploadedFile::fake()->createWithContent('licence.pdf', "%PDF-1.4\n%test document\n"))->toMediaCollection('kyc_trade_licence');

        $this->actingAs($this->reviewer('support'))
            ->get(route('admin.kyc.download', [$organization, 'trade_licence']))
            ->assertOk();
    }

    public function test_organization_members_cannot_open_kyc_documents_through_the_admin_route(): void
    {
        Storage::fake('local');
        $owner = User::factory()->withTwoFactor()->create();
        $organization = Organization::factory()->withMember(OrganizationRole::Owner, $owner)->create();
        $organization->addMedia(UploadedFile::fake()->createWithContent('licence.pdf', "%PDF-1.4\n%test document\n"))->toMediaCollection('kyc_trade_licence');

        $this->actingAs($owner)
            ->get(route('admin.kyc.download', [$organization, 'trade_licence']))
            ->assertForbidden();
    }

    public function test_unknown_document_names_return_404(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->reviewer('admin'))
            ->get(route('admin.kyc.download', [$organization, 'passwords']))
            ->assertNotFound();
    }

    private function reviewer(string $role): User
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->assignRole(Role::findOrCreate($role));

        return $user;
    }
}
