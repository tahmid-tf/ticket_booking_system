<?php

namespace App\Http\Controllers;

use App\Models\OrganizationInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Show a team invitation and accept it only when the signed-in user's email or phone
 * matches the invitation.
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $invitation = OrganizationInvitation::findPendingByToken($token);
        $user = $request->user();

        // Bring guests back here after they sign in or register.
        if ($user === null && $invitation !== null) {
            redirect()->setIntendedUrl($request->fullUrl());
        }

        return Inertia::render('invitations/show', [
            'token' => $token,
            'invitation' => $invitation ? [
                'organization' => $invitation->organization->name,
                'role' => $invitation->role->value,
                'inviter' => $invitation->inviter?->name,
                'addressedToYou' => $user ? $invitation->isAddressedTo($user) : null,
            ] : null,
        ]);
    }

    /**
     * Match the invitation to the signed-in user, then switch to the invited organization.
     * Existing members keep their current role.
     */
    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = OrganizationInvitation::findPendingByToken($token);
        $user = $request->user();

        abort_if($invitation === null, 404);

        if (! $invitation->isAddressedTo($user)) {
            return back()->with('error', __('This invitation was sent to a different email or phone number.'));
        }

        DB::transaction(function () use ($invitation, $user) {
            $organization = $invitation->organization;

            if (! $user->belongsToOrganization($organization)) {
                $organization->members()->attach($user, ['role' => $invitation->role]);
            }

            $invitation->update(['accepted_at' => now()]);
            $user->forceFill(['current_organization_id' => $organization->id])->save();

            activity('organizer')->causedBy($user)->performedOn($organization)
                ->withProperties(['role' => $invitation->role->value])->log('member_joined');
        });

        return redirect()->route('organizer.dashboard')
            ->with('success', __('Welcome to :organization.', ['organization' => $invitation->organization->name]));
    }
}
