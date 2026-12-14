<?php

namespace Tests\Feature\Organizer;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('organizer.dashboard'))->assertRedirect(route('login'));
    }

    /**
     * @return array<string, array{0: string|null, 1: array<string, int>, 2: bool}>
     */
    public static function staffNoticeCases(): array
    {
        return [
            'staff without an organization' => ['admin', [], true],
            'staff who chose to continue anyway' => ['admin', ['as_organizer' => 1], false],
            'finance staff' => ['finance', [], true],
            'regular user' => [null, [], false],
        ];
    }

    /**
     * @param  array<string, int>  $query
     */
    #[DataProvider('staffNoticeCases')]
    public function test_platform_staff_get_a_note_instead_of_onboarding(?string $role, array $query, bool $expected): void
    {
        $user = User::factory()->create();

        if ($role !== null) {
            $user->assignRole(Role::findOrCreate($role));
        }

        $this->actingAs($user)
            ->get(route('organizer.onboarding', $query))
            ->assertInertia(fn (Assert $page) => $page->component('organizer/onboarding')->where('staffNotice', $expected));
    }

    public function test_users_without_an_organization_are_sent_to_setup(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('organizer.dashboard'))
            ->assertRedirect(route('organizer.onboarding'));

        $this->get(route('organizer.onboarding'))
            ->assertInertia(fn (Assert $page) => $page->component('organizer/onboarding')->where('kyc', null));
    }

    public function test_one_form_sets_up_the_organization_and_opens_the_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('organizer.onboarding.store'), $this->setupForm())->assertRedirect(route('organizer.dashboard'));
        $this->get(route('organizer.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('organizer/dashboard'));

        $organization = Organization::sole();
        $this->assertSame('nightjar-live', $organization->slug);
        $this->assertSame('+8801712345678', $organization->phone);
        $this->assertSame(OrganizationRole::Owner, $user->fresh()->roleIn($organization));
        $this->assertSame($organization->id, $user->fresh()->current_organization_id);
        $this->assertNotNull($organization->kyc_submitted_at);
        $this->assertSame(KycStatus::Pending, $organization->kyc_status);
        $this->assertSame('local', $organization->getFirstMedia('kyc_trade_licence')->disk);
        $this->assertTrue($organization->hasMedia('kyc_owner_nid'));
    }

    public function test_setup_finishes_an_organization_that_never_sent_its_documents(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();

        $this->actingAs($user)->post(route('organizer.onboarding.store'), $this->setupForm())->assertRedirect(route('organizer.dashboard'));

        $this->assertSame($organization->id, Organization::sole()->id);
        $this->assertNotNull($organization->fresh()->kyc_submitted_at);
    }

    public function test_setup_without_documents_creates_nothing(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('organizer.onboarding.store'), Arr::except($this->setupForm(), ['trade_licence_file', 'owner_nid_file']))
            ->assertSessionHasErrors(['trade_licence_file', 'owner_nid_file']);

        $this->assertSame(0, Organization::count());
    }

    public function test_managers_edit_the_public_profile_after_setup(): void
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->onboarded()->withMember(OrganizationRole::Manager, $user)->create();

        $this->actingAs($user)->get(route('organizer.details'))->assertInertia(fn (Assert $page) => $page->component('organizer/details')->where('profile.slug', $organization->slug));
        $this->post(route('organizer.details.update'), [
            'name' => 'New Name',
            'slug' => $organization->slug,
            'email' => 'hello@nightjar.example',
            'phone' => '01712345678',
            'logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Name', $organization->fresh()->name);
        $this->assertTrue($organization->fresh()->hasMedia('logo'));
    }

    public function test_organization_slug_must_be_unique(): void
    {
        Organization::factory()->create(['slug' => 'nightjar-live']);

        $user = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Owner, $user)->create();

        $this->actingAs($user)->post(route('organizer.details.update'), [
            'name' => 'Nightjar Live',
            'slug' => 'nightjar-live',
            'email' => 'hello@nightjar.example',
            'phone' => '01712345678',
        ])->assertSessionHasErrors('slug');
    }

    public function test_resubmitting_after_rejection_returns_to_pending_review(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();
        $organization->addMedia(UploadedFile::fake()->image('licence.jpg'))->toMediaCollection('kyc_trade_licence');
        $organization->addMedia(UploadedFile::fake()->image('nid.jpg'))->toMediaCollection('kyc_owner_nid');
        $organization->update(['kyc_status' => KycStatus::Rejected, 'kyc_submitted_at' => now()->subDay()]);

        $this->actingAs($user)->post(route('organizer.details.verification'), [
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
        ])->assertSessionHasNoErrors();

        $this->assertSame(KycStatus::Pending, $organization->fresh()->kyc_status);
    }

    public function test_details_saved_with_another_app_key_can_be_entered_again(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();
        $organization->addMedia(UploadedFile::fake()->image('licence.jpg'))->toMediaCollection('kyc_trade_licence');
        $organization->addMedia(UploadedFile::fake()->image('nid.jpg'))->toMediaCollection('kyc_owner_nid');
        $organization->update(['kyc_submitted_at' => now()->subDay()]);
        $otherKey = new Encrypter(random_bytes(32), config('app.cipher'));
        DB::table('organizations')->where('id', $organization->id)->update(['trade_licence' => $otherKey->encryptString('OLD'), 'tin' => $otherKey->encryptString('1')]);

        $this->actingAs($user)->get(route('organizer.details'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('kyc.trade_licence', null)->where('kyc.tin', null));

        $this->post(route('organizer.details.verification'), [
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
        ])->assertSessionHasNoErrors();

        $this->assertSame('TRAD/DNCC/123456/2026', $organization->fresh()->trade_licence);
        $this->assertNotSame('123456789012', DB::table('organizations')->where('id', $organization->id)->value('tin'), 'it is stored encrypted');
    }

    public function test_scanners_cannot_change_organization_details(): void
    {
        $scanner = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Scanner, $scanner)->create();

        $this->actingAs($scanner)->get(route('organizer.details'))->assertForbidden();
        $this->post(route('organizer.details.update'), [
            'name' => 'Hijacked',
            'slug' => 'hijacked',
            'email' => 'x@example.com',
            'phone' => '01712345678',
        ])->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function setupForm(): array
    {
        return [
            'name' => 'Nightjar Live',
            'email' => 'hello@nightjar.example',
            'phone' => '01712345678',
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
            'trade_licence_file' => UploadedFile::fake()->createWithContent('licence.pdf', "%PDF-1.4\n%test document\n"),
            'owner_nid_file' => UploadedFile::fake()->image('nid.jpg'),
        ];
    }

    /**
     * @return array{0: User, 1: Organization}
     */
    private function ownerWithOrganization(): array
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->withMember(OrganizationRole::Owner, $user)->create();

        return [$user, $organization];
    }
}
