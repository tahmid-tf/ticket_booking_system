<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreOrganizationRequest;
use App\Http\Requests\Organizer\StoreVerificationRequest;
use App\Models\Organization;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Organizer details after setup: the public profile and the verification papers.
 */
class OrganizationController extends Controller
{
    public function edit(Request $request): Response
    {
        $organization = $this->organization($request);
        Gate::authorize('viewOperations', $organization);

        return Inertia::render('organizer/details', [
            'profile' => [
                ...$organization->only('name', 'slug', 'email', 'phone', 'website', 'bio'),
                'logo_url' => $organization->logoUrl(),
            ],
            'kyc' => $organization->kycDetails(),
            'canManage' => $request->user()->can('update', $organization),
        ]);
    }

    public function update(StoreOrganizationRequest $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $organization->update([...$request->safe()->except('logo'), 'phone' => PhoneNumber::normalize($request->string('phone'))]);

        if ($request->hasFile('logo')) {
            $organization->addMediaFromRequest('logo')->toMediaCollection('logo');
        }

        return back()->with('success', __('Organizer details saved.'));
    }

    public function updateVerification(StoreVerificationRequest $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $organization->saveKycDetails($request->validated());
        $organization->submitKyc($request->user());

        return back()->with('success', __('Documents saved.'));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
