<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecuritySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_a_recent_password_confirmation(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('settings.security'))
            ->assertRedirect(route('password.confirm'));
    }

    public function test_shows_the_setup_key_while_two_factor_awaits_confirmation(): void
    {
        $user = User::factory()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')]);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('settings.security'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/security')
                ->where('twoFactor.confirmed', false)
                ->where('twoFactor.setupKey', 'JBSWY3DPEHPK3PXP')
                ->where('twoFactor.recoveryCodes', []));
    }

    public function test_shows_recovery_codes_once_two_factor_is_confirmed(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('settings.security'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('twoFactor.confirmed', true)
                ->where('twoFactor.setupKey', null)
                ->where('twoFactor.recoveryCodes', ['recovery-code-one', 'recovery-code-two']));
    }

    public function test_an_account_without_a_password_can_set_one(): void
    {
        $user = User::factory()->create(['password' => null]);

        $this->actingAs($user)->get(route('settings.security'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('hasPassword', false)->where('twoFactor', null));

        $this->post(route('settings.password.store'), ['password' => 'a-strong-password', 'password_confirmation' => 'a-strong-password'])
            ->assertRedirect(route('settings.security'));

        $this->assertTrue(Hash::check('a-strong-password', $user->fresh()->password));
        $this->get(route('settings.security'))->assertInertia(fn (Assert $page) => $page->where('hasPassword', true));
    }

    public function test_an_existing_password_cannot_be_replaced_without_the_current_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('settings.password.store'), ['password' => 'a-strong-password', 'password_confirmation' => 'a-strong-password'])
            ->assertForbidden();

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_two_factor_needs_a_password_first(): void
    {
        $this->actingAs(User::factory()->create(['password' => null]));

        $this->post(route('two-factor.enable'))->assertRedirect(route('password.confirm'));
        $this->get(route('password.confirm'))->assertRedirect(route('settings.security'));
    }
}
