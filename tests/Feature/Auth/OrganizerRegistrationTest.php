<?php

namespace Tests\Feature\Auth;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class OrganizerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_a_new_organizer_goes_from_sign_up_to_the_dashboard_without_a_password(): void
    {
        $this->register()->assertRedirect(route('phone.verify'));

        $user = User::sole();
        $organization = Organization::sole();
        $this->assertNull($user->password);
        $this->assertSame('nightjar-live', $organization->slug);
        $this->assertSame('+8801712345678', $organization->phone);
        $this->assertSame('nusrat@example.com', $organization->email);
        $this->assertSame(OrganizationRole::Owner, $user->roleIn($organization));

        $this->assertTrue($organization->hasMedia('kyc_trade_licence'));
        $this->assertNull($organization->kyc_submitted_at, 'Staff only review sign-ups with a confirmed number.');

        preg_match('/\b(\d{6})\b/', SmsLog::sole()->message, $matches);
        $this->post(route('phone.verify.store'), ['code' => $matches[1]])->assertRedirect(route('organizer.dashboard'));

        $this->assertNotNull($organization->fresh()->kyc_submitted_at);
        $this->get(route('organizer.dashboard'))->assertOk();
    }

    public function test_confirming_the_number_by_signing_in_also_finishes_the_sign_up(): void
    {
        $this->register();
        $this->post(route('logout'));
        $this->post(route('otp.send'), ['phone' => '01712345678'])->assertSessionHasErrors('phone');
        $this->travel(61)->seconds();
        $this->post(route('otp.send'), ['phone' => '01712345678']);

        preg_match('/\b(\d{6})\b/', SmsLog::latest('id')->value('message'), $matches);
        $this->post(route('otp.login'), ['phone' => '01712345678', 'code' => $matches[1]])->assertSessionHasNoErrors();

        $this->get(route('organizer.dashboard'))->assertOk();
    }

    public function test_a_password_given_at_sign_up_works_for_signing_in(): void
    {
        $this->register(['password' => 'a-strong-password', 'password_confirmation' => 'a-strong-password'])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        $this->post(route('login.store'), ['login' => 'nusrat@example.com', 'password' => 'a-strong-password'])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs(User::sole());
    }

    /**
     * @param  array<string, string>  $password
     */
    #[TestWith([['password' => 'a-strong-password', 'password_confirmation' => 'something-else']], 'mismatch')]
    #[TestWith([['password' => 'a-strong-password']], 'not confirmed')]
    #[TestWith([['password' => '', 'password_confirmation' => 'a-strong-password']], 'only confirmed')]
    #[TestWith([['password' => 'short', 'password_confirmation' => 'short']], 'too short')]
    public function test_a_bad_password_is_refused_instead_of_ignored(array $password): void
    {
        $this->register($password)->assertSessionHasErrors('password');

        $this->assertSame(0, User::count());
    }

    public function test_a_mistyped_number_can_be_corrected_before_it_is_confirmed(): void
    {
        $this->register();

        $this->put(route('phone.verify.number'), ['phone' => '01812345678'])->assertSessionHasNoErrors();

        $this->assertSame('+8801812345678', User::sole()->phone);
        $this->assertSame('+8801812345678', Organization::sole()->phone);
        $sms = SmsLog::latest('id')->first();
        $this->assertSame('+8801812345678', $sms->to);
        preg_match('/\b(\d{6})\b/', $sms->message, $matches);
        $this->post(route('phone.verify.store'), ['code' => $matches[1]])->assertRedirect(route('organizer.dashboard'));
    }

    public function test_documents_are_required_at_sign_up(): void
    {
        $this->register(['trade_licence_file' => null, 'owner_nid_file' => null])->assertSessionHasErrors(['trade_licence_file', 'owner_nid_file']);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_the_page_address_gets_a_random_ending_when_the_name_is_taken(): void
    {
        Organization::factory()->create(['slug' => 'nightjar-live']);

        $this->register();

        $this->assertMatchesRegularExpression('/^nightjar-live-[a-z0-9]{5}$/', User::sole()->organizations()->sole()->slug);
    }

    public function test_a_number_or_email_with_an_account_is_refused_and_creates_nothing(): void
    {
        User::factory()->create(['phone' => '+8801712345678', 'email' => 'nusrat@example.com']);

        $this->register()->assertSessionHasErrors(['phone', 'email']);

        $this->assertGuest();
        $this->assertSame(0, Organization::count());
    }

    public function test_signed_in_visitors_go_to_the_organizer_area(): void
    {
        $this->actingAs(User::factory()->create())->get(route('organizer.register'))->assertRedirect(route('organizer.dashboard'));
    }

    public function test_sign_in_offers_organizer_sign_up_only_on_the_way_to_the_organizer_area(): void
    {
        $this->get(route('organizer.dashboard'));
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('forOrganizer', true));

        $this->withSession(['url.intended' => url('/organizers/nightjar-live')])
            ->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('forOrganizer', false));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function register(array $overrides = []): TestResponse
    {
        return $this->post(route('organizer.register.store'), [
            'organization_name' => 'Nightjar Live',
            'name' => 'Nusrat Jahan',
            'phone' => '01712-345678',
            'email' => 'Nusrat@Example.com',
            'legal_name' => 'Nightjar Live Ltd.',
            'trade_licence' => 'TRAD/DNCC/123456/2026',
            'tin' => '123456789012',
            'trade_licence_file' => UploadedFile::fake()->image('licence.jpg'),
            'owner_nid_file' => UploadedFile::fake()->image('nid.jpg'),
            ...$overrides,
        ]);
    }
}
