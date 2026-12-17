<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_signs_in_with_a_phone_number_in_any_local_format(): void
    {
        $user = User::factory()->create(['phone' => '+8801712345678']);

        $this->post(route('login.store'), ['login' => '01712 345678', 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_signs_in_with_an_email_address_case_insensitively(): void
    {
        $user = User::factory()->create(['email' => 'organizer@example.com']);

        $this->post(route('login.store'), ['login' => 'Organizer@Example.com', 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_organizers_land_on_their_dashboard(): void
    {
        $user = User::factory()->create(['email' => 'organizer@example.com']);
        Organization::factory()->withMember(user: $user)->create();

        $this->post(route('login.store'), ['login' => 'organizer@example.com', 'password' => 'password'])
            ->assertRedirect(route('organizer.dashboard'));
    }

    public function test_staff_land_on_the_admin_panel(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com']);
        $user->assignRole(Role::findOrCreate('support'));

        $this->post(route('login.store'), ['login' => 'staff@example.com', 'password' => 'password'])
            ->assertRedirect(route('filament.admin.pages.dashboard'));
    }

    public function test_staff_signing_in_from_the_app_get_a_full_page_load_of_the_admin_panel(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com']);
        $user->assignRole(Role::findOrCreate('support'));

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post(route('login.store'), ['login' => 'staff@example.com', 'password' => 'password'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('filament.admin.pages.dashboard'));
    }

    public function test_organizers_signing_in_from_the_app_stay_inside_it(): void
    {
        $user = User::factory()->create(['email' => 'organizer@example.com']);
        Organization::factory()->withMember(user: $user)->create();

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post(route('login.store'), ['login' => 'organizer@example.com', 'password' => 'password'])
            ->assertRedirect(route('organizer.dashboard'));
    }

    public function test_staff_passing_the_two_factor_challenge_get_a_full_page_load_of_the_admin_panel(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->assignRole(Role::findOrCreate('admin'));
        $this->post(route('login.store'), ['login' => $user->email, 'password' => 'password']);

        $code = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));

        $this->withHeaders(['X-Inertia' => 'true'])
            ->post(route('two-factor.login.store'), ['code' => $code])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('filament.admin.pages.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_page_asked_for_first_wins_over_the_dashboard(): void
    {
        $user = User::factory()->create(['email' => 'organizer@example.com']);
        Organization::factory()->withMember(user: $user)->create();

        $this->get(route('organizer.team'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['login' => 'organizer@example.com', 'password' => 'password'])
            ->assertRedirect(route('organizer.team'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['login' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_accounts_with_two_factor_must_pass_the_challenge(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), ['login' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->assertGuest();
    }
}
