<?php

namespace Tests\Feature\Admin;

use App\Enums\OrganizationRole;
use App\Filament\Resources\Organizations\Pages\ViewOrganization;
use App\Filament\Resources\Staff\Pages\ManageStaff;
use App\Models\Organization;
use App\Models\User;
use App\Support\Admin\Impersonation;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAndImpersonationTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_a_super_admin_adds_and_removes_staff(): void
    {
        $this->signInAsStaff('super_admin');
        $user = User::factory()->create(['email' => 'new.hire@example.com']);

        Livewire::test(ManageStaff::class)->callAction('add', ['email' => 'new.hire@example.com', 'roles' => ['support']]);
        $this->assertTrue($user->fresh()->hasRole('support'));

        Livewire::test(ManageStaff::class)->callAction(TestAction::make('roles')->table($user), ['roles' => []]);
        $this->assertFalse($user->fresh()->hasAnyRole(User::ADMIN_ROLES));
        $this->assertSame(2, Activity::where('description', 'staff_roles_changed')->count());
    }

    public function test_a_super_admin_cannot_remove_their_own_super_admin_role(): void
    {
        $me = $this->signInAsStaff('super_admin');

        Livewire::test(ManageStaff::class)
            ->callAction(TestAction::make('roles')->table($me), ['roles' => ['admin']])
            ->assertNotified(__('You cannot remove your own super admin role.'));

        $this->assertTrue($me->fresh()->hasRole('super_admin'));
    }

    public function test_an_admin_signs_in_as_an_organizer_and_back(): void
    {
        [$organization, $owner] = $this->organizationWithOwner();
        $admin = $this->signInAsStaff('admin');

        Livewire::test(ViewOrganization::class, ['record' => $organization->getRouteKey()])
            ->callAction('impersonate')
            ->assertRedirect(route('organizer.dashboard'));

        $this->assertAuthenticatedAs($owner);
        $this->assertSame($admin->id, session(Impersonation::SESSION_KEY));
        $this->get(route('organizer.dashboard'))->assertOk()->assertInertia(fn ($page) => $page->where('impersonating.name', $owner->name));
        $this->get('/admin')->assertForbidden();

        $this->post(route('impersonate.stop'))->assertRedirect(url('/admin'));

        $this->assertAuthenticatedAs($admin);
        $this->assertSame(['impersonation_started', 'impersonation_ended'], Activity::orderBy('id')->pluck('description')->all());
    }

    public function test_account_changes_are_blocked_while_impersonating(): void
    {
        [, $owner] = $this->organizationWithOwner();
        $admin = $this->signInAsStaff('admin');
        app(Impersonation::class)->start($admin, $owner);

        $this->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'N3w-passw0rd!', 'password_confirmation' => 'N3w-passw0rd!'])
            ->assertSessionHas('error');

        $this->assertTrue(Hash::check('password', $owner->fresh()->password));
    }

    public function test_staff_accounts_cannot_be_impersonated_and_support_cannot_impersonate(): void
    {
        $admin = User::factory()->withTwoFactor()->create();
        $admin->assignRole(Role::findOrCreate('admin'));
        $otherStaff = User::factory()->create();
        $otherStaff->assignRole(Role::findOrCreate('finance'));
        [, $owner] = $this->organizationWithOwner();
        $support = User::factory()->create();
        $support->assignRole(Role::findOrCreate('support'));

        $impersonation = app(Impersonation::class);

        $this->assertFalse($impersonation->canImpersonate($admin, $otherStaff));
        $this->assertFalse($impersonation->canImpersonate($admin, $admin));
        $this->assertFalse($impersonation->canImpersonate($support, $owner));
        $this->assertTrue($impersonation->canImpersonate($admin, $owner));
    }

    /**
     * @return array{Organization, User}
     */
    private function organizationWithOwner(): array
    {
        $organization = Organization::factory()->onboarded()->verified()->create();
        $owner = User::factory()->create();
        $organization->members()->attach($owner, ['role' => OrganizationRole::Owner]);

        return [$organization, $owner];
    }
}
