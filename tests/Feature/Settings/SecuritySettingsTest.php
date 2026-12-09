<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
