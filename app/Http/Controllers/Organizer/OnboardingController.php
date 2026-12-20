<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreOnboardingRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organizer setup for people who already have an account: one form with the
 * organization and its verification papers, then the dashboard. New organizers
 * give the same details when they sign up (OrganizerRegistrationController).
 */
class OnboardingController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $organization = $user->resolveCurrentOrganization();

        if ($organization?->hasCompletedOnboarding()) {
            return redirect()->route('organizer.dashboard');
        }

        return Inertia::render('organizer/onboarding', [
            // Platform staff usually land here by mistake: explain before they set up an organization.
            'staffNotice' => $organization === null && $user->hasAnyRole(User::ADMIN_ROLES) && ! $request->boolean('as_organizer'),
            'organization' => [
                'name' => $organization?->name,
                'email' => $organization?->email ?? $user->email,
                'phone' => $organization?->phone ?? $user->phone,
            ],
            'kyc' => $organization?->kycDetails(),
        ]);
    }

    /**
     * Reuse an organization started during an earlier visit, or create one for the owner.
     * Submit the verification documents in the same transaction.
     */
    public function store(StoreOnboardingRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user) {
            $attributes = [...$request->safe()->only('name', 'email'), 'phone' => PhoneNumber::normalize($request->string('phone'))];
            $organization = $user->resolveCurrentOrganization();

            if ($organization) {
                $organization->update($attributes);
            } else {
                $organization = Organization::createOwnedBy($user, $attributes + ['slug' => Organization::uniqueSlug($attributes['name'])]);
            }

            $organization->saveKycDetails($request->validated());
            $organization->submitKyc($user);
        });

        return redirect()->route('organizer.dashboard')->with('success', __('You are set up. You can create events while we verify your documents.'));
    }
}
