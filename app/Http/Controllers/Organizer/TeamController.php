<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreInvitationRequest;
use App\Http\Requests\Organizer\StoreManagerAccountRequest;
use App\Models\Event;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Rules\BangladeshPhone;
use App\Support\PhoneNumber;
use App\Support\Sms\SmsManager;
use App\Support\Team\ManagerAccounts;
use App\Support\Team\ScannerAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manage team invitations, membership roles and staff logins. Accounts created by the
 * organization have their own controls for suspending and restoring access.
 */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        $canManage = true;

        return Inertia::render('organizer/team', [
            'members' => $organization->members()->whereNull('managed_by_organization_id')->with('scannerEvents')->orderBy('name')->get()->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone ? PhoneNumber::mask($member->phone) : null,
                'role' => $member->pivot->role->value,
                'is_you' => $member->is($request->user()),
                'events' => $member->pivot->role === OrganizationRole::Scanner ? $this->assignedEvents($member, $organization) : [],
            ]),
            'scannerAccounts' => $organization->scannerAccounts()->withTrashed()->with('scannerEvents')->orderBy('id')->get()->map(fn (User $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'phone' => $account->phone ? PhoneNumber::local($account->phone) : null,
                'password' => $canManage ? $account->scanner_password : null,
                'deleted_at' => $account->deleted_at?->toIso8601String(),
                'frozen_at' => $account->frozen_at?->toIso8601String(),
                'events' => $this->assignedEvents($account, $organization),
            ]),
            'managerAccounts' => $organization->managerAccounts()->withTrashed()->orderBy('name')->get()->map(fn (User $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'email' => $account->email,
                'phone' => $account->phone ? PhoneNumber::local($account->phone) : null,
                'password' => $canManage ? $account->scanner_password : null,
                'deleted_at' => $account->deleted_at?->toIso8601String(),
                'frozen_at' => $account->frozen_at?->toIso8601String(),
            ]),
            'newScannerLogins' => $request->session()->get('scanner_logins', []),
            'invitations' => $organization->invitations()->pending()->latest()->get()->map(fn (OrganizationInvitation $invitation) => [
                'id' => $invitation->id,
                'contact' => $invitation->email ?? PhoneNumber::mask($invitation->phone),
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]),
            'canManage' => $canManage,
        ]);
    }

    public function invite(StoreInvitationRequest $request, SmsManager $sms): RedirectResponse
    {
        $organization = $this->organization($request);
        $email = $request->contactEmail();
        $phone = $request->contactPhone();

        $isMember = $organization->members()
            ->where(fn ($query) => $email ? $query->where('email', $email) : $query->where('phone', $phone))
            ->exists();

        if ($isMember) {
            throw ValidationException::withMessages(['contact' => __('This person is already on your team.')]);
        }

        // A new invite to the same person replaces the old one.
        $organization->invitations()->pending()
            ->where($email ? 'email' : 'phone', $email ?? $phone)
            ->delete();

        [$invitation, $token] = OrganizationInvitation::issue($organization, $request->user(), $request->enum('role', OrganizationRole::class), $email, $phone);
        $url = route('invitations.show', $token);

        if ($email) {
            Notification::route('mail', $email)->notify(new OrganizationInvitationNotification($invitation, $url));
        } else {
            $sms->sendMessage($phone, __(':organization invited you to their team on :brand: :url', [
                'organization' => $organization->name,
                'brand' => config('brand.name'),
                'url' => $url,
            ]), $invitation, $organization);
        }

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['contact' => $email ?? $phone, 'role' => $invitation->role->value])->log('member_invited');

        return back()->with('success', __('Invitation sent.'));
    }

    /**
     * The first click makes six shared scanner logins; every later click adds one.
     */
    public function generateScanners(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);

        $logins = ScannerAccounts::generate($organization);

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['emails' => array_column($logins, 'email')])->log('scanner_accounts_created');

        return back()
            ->with('scanner_logins', $logins)
            ->with('success', trans_choice('{1} Scanner account created.|[2,*] :count scanner accounts created.', count($logins), ['count' => count($logins)]));
    }

    /**
     * A manager login with the details the organizer typed in, not generated ones.
     */
    public function storeManager(StoreManagerAccountRequest $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $account = ManagerAccounts::create($organization, [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->phone(),
            'password' => $request->string('password')->toString(),
        ]);

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['account_id' => $account->id, 'email' => $account->email])->log('manager_account_created');

        return back()->with('success', __('Manager account created for :name.', ['name' => $account->name]));
    }

    /**
     * Update the name and phone when a shared account changes hands. Its sign-in email stays
     * the same.
     */
    public function updateAccount(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account);

        $request->merge(['phone' => filled($request->input('phone')) ? $request->input('phone') : null]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', new BangladeshPhone],
        ]);
        $phone = $validated['phone'] === null ? null : PhoneNumber::normalize($validated['phone']);

        if ($phone !== null && User::withTrashed()->where('phone', $phone)->whereKeyNot($account->id)->exists()) {
            throw ValidationException::withMessages(['phone' => __('This mobile number already has an account.')]);
        }

        $account->forceFill([
            'name' => trim($validated['name']),
            'phone' => $phone,
            'phone_verified_at' => $phone === $account->phone ? $account->phone_verified_at : null,
        ])->save();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id, 'name' => $account->name, 'phone' => $phone])->log('staff_account_updated');

        return back()->with('success', __('Account updated.'));
    }

    /**
     * Update the sign-in hash and the encrypted copy shared with the organizer together.
     * Rotate the token used for remembered logins.
     */
    public function updateAccountPassword(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account);
        $validated = $request->validate(['password' => ['required', 'string', Password::default()]]);

        $account->forceFill(['password' => $validated['password'], 'scanner_password' => $validated['password'], 'remember_token' => Str::random(60)])->save();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id])->log('staff_password_changed');

        return back()->with('success', __('Password changed.'));
    }

    /**
     * Pauses a login without deleting it: whoever is signed in is signed out, and nobody can sign in until it is unfrozen.
     */
    public function freezeAccount(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account);
        $account->forceFill(['frozen_at' => now(), 'remember_token' => Str::random(60)])->save();
        DB::table(config('session.table', 'sessions'))->where('user_id', $account->id)->delete();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id])->log('staff_account_frozen');

        return back()->with('success', __(':name is frozen and signed out.', ['name' => $account->name]));
    }

    public function unfreezeAccount(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account);
        $account->forceFill(['frozen_at' => null])->save();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id])->log('staff_account_unfrozen');

        return back()->with('success', __(':name can sign in again.', ['name' => $account->name]));
    }

    /**
     * Accounts are only ever soft-deleted, so the organizer can bring them back.
     */
    public function destroyAccount(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account);
        $account->delete();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id])->log('staff_account_deleted');

        return back()->with('success', __('Account deleted. You can restore it any time.'));
    }

    public function restoreAccount(Request $request, int $account): RedirectResponse
    {
        $account = $this->staffAccount($request, $account, trashed: true);
        $account->restore();

        activity('organizer')->causedBy($request->user())->performedOn($this->organization($request))
            ->withProperties(['account_id' => $account->id])->log('staff_account_restored');

        return back()->with('success', __('Account restored.'));
    }

    public function updateMember(Request $request, User $member): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        abort_unless($member->belongsToOrganization($organization) && ! $member->isManagedAccount(), 404);

        $validated = $request->validate(['role' => ['required', Rule::enum(OrganizationRole::class)]]);
        $role = OrganizationRole::from($validated['role']);

        if ($role !== OrganizationRole::Owner) {
            $this->ensureAnotherOwnerRemains($organization, $member);
        }

        // Manager permissions only mean something for managers; a new role starts clean.
        $organization->members()->updateExistingPivot($member->id, ['role' => $role, 'permissions' => null]);

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['member_id' => $member->id, 'role' => $role->value])->log('member_role_changed');

        return back()->with('success', __('Role updated.'));
    }

    /**
     * Remove this membership without deleting the person's account. Clear their selected
     * organization if they were working in it.
     */
    public function removeMember(Request $request, User $member): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        abort_unless($member->belongsToOrganization($organization) && ! $member->isManagedAccount(), 404);

        $this->ensureAnotherOwnerRemains($organization, $member);

        $organization->members()->detach($member->id);

        if ($member->current_organization_id === $organization->id) {
            $member->forceFill(['current_organization_id' => null])->save();
        }

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['member_id' => $member->id])->log('member_removed');

        return back()->with('success', __('Removed from the team.'));
    }

    public function destroyInvitation(Request $request, OrganizationInvitation $invitation): RedirectResponse
    {
        abort_unless($invitation->organization_id === $this->organization($request)->id, 404);
        Gate::authorize('delete', $invitation);

        $invitation->delete();

        return back()->with('success', __('Invitation cancelled.'));
    }

    /**
     * One of this organization's own scanner or manager logins, for the owner to manage.
     */
    private function staffAccount(Request $request, int $id, bool $trashed = false): User
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);

        $query = $organization->staffAccounts();

        return ($trashed ? $query->onlyTrashed() : $query)->findOrFail($id);
    }

    /**
     * @return list<array{ulid: string, title: string, starts_at: string}>
     */
    private function assignedEvents(User $user, Organization $organization): array
    {
        return $user->scannerEvents
            ->where('organization_id', $organization->id)
            ->sortByDesc('starts_at')
            ->map(fn (Event $event) => ['ulid' => $event->ulid, 'title' => $event->title, 'starts_at' => $event->starts_at->toIso8601String()])
            ->values()
            ->all();
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * Apply the same last-owner check to both role changes and removals so someone can
     * always manage the team.
     *
     * @throws ValidationException when the member is the organization's only owner
     */
    private function ensureAnotherOwnerRemains(Organization $organization, User $member): void
    {
        $isOwner = $member->roleIn($organization) === OrganizationRole::Owner;
        $owners = $organization->members()->wherePivot('role', OrganizationRole::Owner->value)->count();

        if ($isOwner && $owners <= 1) {
            throw ValidationException::withMessages(['member' => __('Every organization needs at least one owner.')]);
        }
    }
}
