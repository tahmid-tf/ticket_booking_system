<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminPanelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_app_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_regular_users_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->withTwoFactor()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admins_without_two_factor_are_sent_to_security_settings(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::create(['name' => 'super_admin']));

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('settings.security'));
    }

    public function test_platform_admins_with_two_factor_can_open_the_admin_panel(): void
    {
        $admin = User::factory()->withTwoFactor()->create();
        $admin->assignRole(Role::create(['name' => 'super_admin']));

        $this->actingAs($admin)->get('/admin')->assertOk();
    }
}
