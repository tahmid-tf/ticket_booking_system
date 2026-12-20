<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\ManagerPermission;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Let owners grant permissions separately to each manager. New managers start with view-only
 * access.
 */
class ManagerAccessController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);

        return Inertia::render('organizer/manager-access', [
            'managers' => $organization->members()
                ->wherePivot('role', OrganizationRole::Manager->value)
                ->orderBy('name')
                ->get()
                ->map(fn (User $manager) => [
                    'id' => $manager->id,
                    'name' => $manager->name,
                    'email' => $manager->email,
                    'frozen' => $manager->isFrozen(),
                    'permissions' => array_values(array_intersect($this->granted($manager->pivot->permissions), $this->availableValues())),
                ]),
            'permissions' => collect(ManagerPermission::available())->map(fn (ManagerPermission $permission) => [
                'value' => $permission->value,
                'label' => $permission->label(),
                'description' => $permission->description(),
                'group' => $permission->group(),
            ]),
        ]);
    }

    /**
     * Replace only permissions available in the editor. Keep grants for disabled features
     * so they survive a temporary feature change.
     */
    public function update(Request $request, User $member): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        abort_unless($member->roleIn($organization) === OrganizationRole::Manager, 404);

        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in($this->availableValues())],
        ]);

        $before = $this->granted($organization->members()->whereKey($member->id)->first()->pivot->permissions);
        // A permission that is switched off for now (e.g. Refunds) keeps whatever it was.
        $kept = array_diff($before, $this->availableValues());
        $after = array_values(array_filter(ManagerPermission::values(), fn (string $value) => in_array($value, [...$validated['permissions'], ...$kept], true)));

        $organization->members()->updateExistingPivot($member->id, ['permissions' => $after]);

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties([
                'member_id' => $member->id,
                'granted' => array_values(array_diff($after, $before)),
                'revoked' => array_values(array_diff($before, $after)),
            ])
            ->log('manager_permissions_changed');

        return back()->with('success', $after === []
            ? __(':name can now only view.', ['name' => $member->name])
            : __('Access for :name saved.', ['name' => $member->name]));
    }

    /**
     * The stored permissions that still exist, in a fixed order.
     *
     * @param  array<int, mixed>|null  $stored
     * @return list<string>
     */
    private function granted(?array $stored): array
    {
        return array_values(array_filter(ManagerPermission::values(), fn (string $value) => in_array($value, $stored ?? [], true)));
    }

    /**
     * @return list<string>
     */
    private function availableValues(): array
    {
        return array_map(fn (ManagerPermission $permission) => $permission->value, ManagerPermission::available());
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
