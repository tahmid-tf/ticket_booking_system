<?php

namespace Tests\Feature\Organizer;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Enums\PayoutAccountType;
use App\Enums\SubscriptionStatus;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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

    public function test_users_without_an_organization_land_on_the_first_step(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('organizer.dashboard'))
            ->assertRedirect(route('organizer.onboarding'));

        $this->get(route('organizer.onboarding'))
            ->assertInertia(fn (Assert $page) => $page->component('organizer/onboarding')->where('step', 'organization'));
    }

    public function test_later_steps_cannot_be_opened_before_earlier_ones(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('organizer.onboarding', ['step' => 'plan']))
            ->assertInertia(fn (Assert $page) => $page->where('step', 'organization'));
    }

    public function test_organization_step_creates_the_organization_with_the_user_as_owner(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('organizer.onboarding.organization'), [
            'name' => 'Nightjar Live',
            'slug' => 'nightjar-live',
            'email' => 'hello@nightjar.example',
            'phone' => '01712345678',
            'logo' => UploadedFile::fake()->image('logo.png', 256, 256),
        ]);

        $response->assertRedirect(route('organizer.onboarding', ['step' => 'verification']));

        $organization = Organization::sole();
        $this->assertSame('+8801712345678', $organization->phone);
        $this->assertSame(OrganizationRole::Owner, $user->fresh()->roleIn($organization));
        $this->assertSame($organization->id, $user->fresh()->current_organization_id);
        $this->assertTrue($organization->hasMedia('logo'));
    }

    public function test_organization_slug_must_be_unique(): void
    {
        Organization::factory()->create(['slug' => 'nightjar-live']);

        $this->actingAs(User::factory()->create())->post(route('organizer.onboarding.organization'), [
            'name' => 'Nightjar Live',
            'slug' => 'nightjar-live',
            'email' => 'hello@nightjar.example',
            'phone' => '01712345678',
        ])->assertSessionHasErrors('slug');
    }

    public function test_verification_step_stores_documents_privately_and_marks_kyc_submitted(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();

        $response = $this->actingAs($user)->post(route('organizer.onboarding.verification'), [
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
            'trade_licence_file' => UploadedFile::fake()->createWithContent('licence.pdf', "%PDF-1.4\n%test document\n"),
            'owner_nid_file' => UploadedFile::fake()->image('nid.jpg'),
        ]);

        $response->assertRedirect(route('organizer.onboarding', ['step' => 'payout']));

        $organization->refresh();
        $this->assertNotNull($organization->kyc_submitted_at);
        $this->assertSame(KycStatus::Pending, $organization->kyc_status);
        $this->assertSame('local', $organization->getFirstMedia('kyc_trade_licence')->disk);
        $this->assertTrue($organization->hasMedia('kyc_owner_nid'));
    }

    public function test_verification_requires_the_trade_licence_and_nid_documents(): void
    {
        [$user] = $this->ownerWithOrganization();

        $this->actingAs($user)->post(route('organizer.onboarding.verification'), [
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
        ])->assertSessionHasErrors(['trade_licence_file', 'owner_nid_file']);
    }

    public function test_resubmitting_after_rejection_returns_to_pending_review(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();
        $organization->addMedia(UploadedFile::fake()->image('licence.jpg'))->toMediaCollection('kyc_trade_licence');
        $organization->addMedia(UploadedFile::fake()->image('nid.jpg'))->toMediaCollection('kyc_owner_nid');
        $organization->update(['kyc_status' => KycStatus::Rejected, 'kyc_submitted_at' => now()->subDay()]);

        $this->actingAs($user)->post(route('organizer.onboarding.verification'), [
            'legal_name' => 'Nightjar Live Entertainment Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
        ])->assertSessionHasNoErrors();

        $this->assertSame(KycStatus::Pending, $organization->fresh()->kyc_status);
    }

    public function test_payout_step_saves_bank_details_encrypted_with_a_masked_hint(): void
    {
        [$user, $organization] = $this->ownerWithOrganization();

        $this->actingAs($user)->post(route('organizer.onboarding.payout'), [
            'type' => 'bank',
            'account_name' => 'Nightjar Live Entertainment Ltd.',
            'bank_name' => 'City Bank',
            'branch' => 'Gulshan',
            'account_number' => '1234567890123',
            'routing_number' => '225261732',
        ])->assertRedirect(route('organizer.onboarding', ['step' => 'plan']));

        $account = $organization->payoutAccounts()->sole();
        $this->assertSame(PayoutAccountType::Bank, $account->type);
        $this->assertSame('City Bank ••0123', $account->display_hint);
        $this->assertSame('1234567890123', $account->details['account_number']);
        $this->assertStringNotContainsString('1234567890123', DB::table('payout_accounts')->value('details'));
    }

    public function test_wallet_payouts_require_a_valid_wallet_number(): void
    {
        [$user] = $this->ownerWithOrganization();

        $this->actingAs($user)->post(route('organizer.onboarding.payout'), [
            'type' => 'bkash',
            'account_name' => 'Nightjar Live',
            'wallet_number' => '12345',
        ])->assertSessionHasErrors('wallet_number');
    }

    public function test_choosing_the_free_plan_activates_it_and_opens_the_dashboard(): void
    {
        [$user, $organization] = $this->ownerWithOrganization(onboardedUpTo: 'payout');
        $starter = Plan::factory()->create(['slug' => 'starter', 'monthly_price' => 0]);

        $this->actingAs($user)->post(route('organizer.onboarding.plan'), ['plan' => 'starter'])
            ->assertRedirect(route('organizer.dashboard'));

        $this->assertSame($starter->id, $organization->fresh()->currentPlan()->id);
        $this->get(route('organizer.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('organizer/dashboard'));
    }

    public function test_a_paid_plan_waits_for_payment_and_starter_rates_apply_meanwhile(): void
    {
        [$user, $organization] = $this->ownerWithOrganization(onboardedUpTo: 'payout');
        $starter = Plan::factory()->create(['slug' => 'starter', 'monthly_price' => 0]);
        Plan::factory()->create(['slug' => 'growth', 'monthly_price' => 299900]);

        $this->actingAs($user)->post(route('organizer.onboarding.plan'), ['plan' => 'growth']);

        $this->assertSame(SubscriptionStatus::Incomplete, $organization->subscriptions()->sole()->status);
        $this->assertSame($starter->id, $organization->fresh()->currentPlan()->id);
    }

    public function test_private_plans_cannot_be_chosen(): void
    {
        [$user] = $this->ownerWithOrganization(onboardedUpTo: 'payout');
        Plan::factory()->create(['slug' => 'enterprise', 'is_public' => false]);

        $this->actingAs($user)->post(route('organizer.onboarding.plan'), ['plan' => 'enterprise'])
            ->assertSessionHasErrors('plan');
    }

    public function test_scanners_cannot_change_organization_or_payout_details(): void
    {
        $scanner = User::factory()->create();
        Organization::factory()->onboarded()->withMember(OrganizationRole::Scanner, $scanner)->create();

        $this->actingAs($scanner)->post(route('organizer.onboarding.organization'), [
            'name' => 'Hijacked',
            'slug' => 'hijacked',
            'email' => 'x@example.com',
            'phone' => '01712345678',
        ])->assertForbidden();

        $this->post(route('organizer.onboarding.payout'), [
            'type' => 'bkash',
            'account_name' => 'Someone',
            'wallet_number' => '01712345678',
        ])->assertForbidden();
    }

    /**
     * @return array{0: User, 1: Organization}
     */
    private function ownerWithOrganization(string $onboardedUpTo = 'organization'): array
    {
        $user = User::factory()->create();
        $organization = Organization::factory()->withMember(OrganizationRole::Owner, $user)->create();

        if ($onboardedUpTo === 'payout') {
            $organization->update(['kyc_submitted_at' => now()]);
            $organization->payoutAccounts()->create(['type' => PayoutAccountType::Bkash, 'account_name' => 'Owner', 'details' => ['wallet_number' => '+8801712345678'], 'display_hint' => 'bKash ••678', 'is_default' => true]);
        }

        return [$user, $organization];
    }
}
