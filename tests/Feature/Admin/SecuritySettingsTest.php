<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\SecuritySettings;
use App\Models\AuditEntry;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SecuritySettingsTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_two_factor_is_required_for_admin_staff_by_default(): void
    {
        $this->signInAsStaff('super_admin');

        $this->get('/admin/security')->assertOk()->assertSee('Required');

        $this->actingAs($this->adminWithoutTwoFactor())
            ->get('/admin')
            ->assertRedirect(route('settings.security'));
    }

    public function test_every_admin_sees_their_own_authenticator_but_only_super_admins_see_the_staff_switch(): void
    {
        $this->signInAsStaff('admin');

        $this->get('/admin/security')->assertOk()
            ->assertSee('Google Authenticator')
            ->assertDontSee('Two-factor sign-in for admin staff');

        Livewire::test(SecuritySettings::class)->assertActionHidden('togglePlatformTwoFactor');
    }

    public function test_an_admin_sets_up_google_authenticator_after_confirming_their_password(): void
    {
        PlatformSetting::put(PlatformSetting::ADMIN_TWO_FACTOR_REQUIRED, false);
        $admin = $this->adminWithoutTwoFactor();
        $this->actingAs($admin);

        $page = Livewire::test(SecuritySettings::class)
            ->call('toggleTwoFactor')
            ->assertSet('tfaMode', 'password')
            ->set('tfaPassword', 'wrong-password')
            ->call('confirmTwoFactorPassword')
            ->assertHasErrors('tfaPassword')
            ->set('tfaPassword', 'password')
            ->call('confirmTwoFactorPassword')
            ->assertSet('tfaMode', 'setup')
            ->assertSee('Set up the app')
            ->set('tfaCode', '000000')
            ->call('confirmTwoFactor')
            ->assertHasErrors('tfaCode');

        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());

        $page->set('tfaCode', app(Google2FA::class)->getCurrentOtp(decrypt($admin->fresh()->two_factor_secret)))
            ->call('confirmTwoFactor')
            ->assertHasNoErrors()
            ->assertSet('tfaMode', 'codes')
            ->assertSee('Recovery codes');

        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('activity_log', ['description' => 'admin.account.two_factor_on', 'causer_id' => $admin->id]);
    }

    public function test_cancelling_setup_leaves_no_half_finished_key(): void
    {
        PlatformSetting::put(PlatformSetting::ADMIN_TWO_FACTOR_REQUIRED, false);
        $admin = $this->adminWithoutTwoFactor();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        Livewire::test(SecuritySettings::class)
            ->call('toggleTwoFactor')
            ->assertSet('tfaMode', 'setup')
            ->call('cancelTwoFactorSetup')
            ->assertSet('tfaMode', 'idle');

        $this->assertNull($admin->fresh()->two_factor_secret);
    }

    public function test_an_admin_turns_their_authenticator_off_only_when_staff_are_not_required_to_use_it(): void
    {
        $admin = $this->signInAsStaff('admin');
        $this->withSession(['auth.password_confirmed_at' => time()]);

        Livewire::test(SecuritySettings::class)->call('toggleTwoFactor')->assertSet('tfaMode', 'idle');
        $this->assertTrue($admin->fresh()->hasTwoFactorEnabled());

        PlatformSetting::put(PlatformSetting::ADMIN_TWO_FACTOR_REQUIRED, false);

        Livewire::test(SecuritySettings::class)
            ->call('toggleTwoFactor')
            ->assertSet('tfaMode', 'confirm-off')
            ->call('turnOffTwoFactor')
            ->assertSet('tfaMode', 'idle');

        $this->assertFalse($admin->fresh()->hasTwoFactorEnabled());
        $this->assertDatabaseHas('activity_log', ['description' => 'admin.account.two_factor_off', 'causer_id' => $admin->id]);
    }

    public function test_a_super_admin_turns_the_requirement_off_and_on_and_each_change_is_audited(): void
    {
        $superAdmin = $this->signInAsStaff('super_admin');

        Livewire::test(SecuritySettings::class)->callAction('togglePlatformTwoFactor');

        $this->assertFalse(PlatformSetting::adminTwoFactorRequired());
        $entry = AuditEntry::where('description', 'admin.security.two_factor_not_required')->sole();
        $this->assertNull($entry->organization_id);
        $this->assertSame($superAdmin->id, $entry->causer_id);
        $this->assertTrue($entry->properties['by_admin']);

        $this->actingAs($this->adminWithoutTwoFactor())->get('/admin')->assertOk();

        $this->actingAs($superAdmin);
        Livewire::test(SecuritySettings::class)->callAction('togglePlatformTwoFactor');

        $this->assertTrue(PlatformSetting::adminTwoFactorRequired());
        $this->assertDatabaseHas('activity_log', ['description' => 'admin.security.two_factor_required', 'organization_id' => null]);
        $this->actingAs($this->adminWithoutTwoFactor())->get('/admin')->assertRedirect(route('settings.security'));
    }

    private function adminWithoutTwoFactor(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('admin'));

        return $user;
    }
}
