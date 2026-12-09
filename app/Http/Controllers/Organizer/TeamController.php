<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreInvitationRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Support\PhoneNumber;
use App\Support\Sms\SmsManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('view', $organization);

        return Inertia::render('organizer/team', [
            'members' => $organization->members()->orderBy('name')->get()->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone ? PhoneNumber::mask($member->phone) : null,
                'role' => $member->pivot->role->value,
                'is_you' => $member->is($request->user()),
            ]),
            'invitations' => $organization->invitations()->pending()->latest()->get()->map(fn (OrganizationInvitation $invitation) => [
                'id' => $invitation->id,
                'contact' => $invitation->email ?? PhoneNumber::mask($invitation->phone),
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ]),
            'canManage' => $request->user()->can('manageTeam', $organization),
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

    public function updateMember(Request $request, User $member): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        abort_unless($member->belongsToOrganization($organization), 404);

        $validated = $request->validate(['role' => ['required', Rule::enum(OrganizationRole::class)]]);
        $role = OrganizationRole::from($validated['role']);

        if ($role !== OrganizationRole::Owner) {
            $this->ensureAnotherOwnerRemains($organization, $member);
        }

        $organization->members()->updateExistingPivot($member->id, ['role' => $role]);

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['member_id' => $member->id, 'role' => $role->value])->log('member_role_changed');

        return back()->with('success', __('Role updated.'));
    }

    public function removeMember(Request $request, User $member): RedirectResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageTeam', $organization);
        abort_unless($member->belongsToOrganization($organization), 404);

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

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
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
