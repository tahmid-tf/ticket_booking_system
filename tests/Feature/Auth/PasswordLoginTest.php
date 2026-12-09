<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
