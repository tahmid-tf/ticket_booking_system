<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreOrganizationRequest;
use App\Http\Requests\Organizer\StoreVerificationRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Two-step organizer setup: organization profile and KYC documents. Each step
 * saves on its own so organizers can leave and come back; the organizer area
 * opens once both are done. Payout accounts and plans are managed from there.
 */
class OnboardingController extends Controller
{
    private const STEPS = ['organization', 'verification'];

    public function show(Request $request): Response|RedirectResponse
    {
        $organization = $request->user()->resolveCurrentOrganization();
        $progress = $organization?->onboardingProgress() ?? array_fill_keys(self::STEPS, false);
        $firstOpenStep = array_search(false, $progress, true);

        if ($firstOpenStep === false && ! $request->has('step')) {
            return redirect()->route('organizer.dashboard');
        }

        // Steps up to the first unfinished one can be opened; later ones cannot.
        $requested = $request->query('step');
        $reachable = array_slice(self::STEPS, 0, $firstOpenStep === false ? count(self::STEPS) : array_search($firstOpenStep, self::STEPS, true) + 1);
        $step = in_array($requested, $reachable, true) ? $requested : ($firstOpenStep ?: 'verification');

        return Inertia::render('organizer/onboarding', [
            // Platform staff usually land here by mistake: explain before they set up an organization.
            'staffNotice' => $organization === null && $request->user()->hasAnyRole(User::ADMIN_ROLES) && ! $request->boolean('as_organizer'),
            'step' => $step,
            'progress' => $progress,
            'organization' => $organization ? [
                'name' => $organization->name,
                'slug' => $organization->slug,
                'email' => $organization->email,
                'phone' => $organization->phone,
                'website' => $organization->website,
                'bio' => $organization->bio,
                'logo_url' => $organization->logoUrl(),
                'legal_name' => $organization->legal_name,
                'trade_licence' => $organization->trade_licence,
                'tin' => $organization->tin,
                'bin' => $organization->bin,
                'kyc_status' => $organization->kyc_status->value,
                'kyc_notes' => $organization->kyc_status === KycStatus::Rejected ? $organization->kyc_notes : null,
                'documents' => collect(Organization::KYC_DOCUMENTS)
                    ->mapWithKeys(fn (string $document) => [$document => $organization->getFirstMedia("kyc_{$document}")?->file_name])
                    ->all(),
            ] : null,
            'defaults' => [
                'email' => $request->user()->email,
                'phone' => $request->user()->phone,
            ],
        ]);
    }

    public function storeOrganization(StoreOrganizationRequest $request): RedirectResponse
    {
        $user = $request->user();
        $attributes = [...$request->safe()->except('logo'), 'phone' => PhoneNumber::normalize($request->string('phone'))];

        $organization = DB::transaction(function () use ($user, $attributes) {
            $organization = $user->resolveCurrentOrganization();

            if ($organization) {
                $organization->update($attributes);

                return $organization;
            }

            $organization = Organization::create($attributes);
            $organization->members()->attach($user, ['role' => OrganizationRole::Owner]);
            $user->forceFill(['current_organization_id' => $organization->id])->save();

            activity('organizer')->causedBy($user)->performedOn($organization)->log('organization_created');

            return $organization;
        });

        if ($request->hasFile('logo')) {
            $organization->addMediaFromRequest('logo')->toMediaCollection('logo');
        }

        return redirect()->route('organizer.onboarding', ['step' => 'verification']);
    }

    public function storeVerification(StoreVerificationRequest $request): RedirectResponse
    {
        $organization = $request->user()->resolveCurrentOrganization();

        foreach (Organization::KYC_DOCUMENTS as $document) {
            if ($request->hasFile("{$document}_file")) {
                $organization->addMediaFromRequest("{$document}_file")->toMediaCollection("kyc_{$document}");
            }
        }

        // Resubmitting after a rejection puts the organization back in the review queue.
        $organization->update([
            ...$request->safe()->only('legal_name', 'trade_licence', 'tin', 'bin'),
            'kyc_status' => $organization->isVerified() ? KycStatus::Verified : KycStatus::Pending,
            'kyc_submitted_at' => now(),
        ]);

        activity('organizer')->causedBy($request->user())->performedOn($organization)->log('kyc_submitted');

        return redirect()->route('organizer.dashboard')->with('success', __('You are set up. You can create events while we verify your documents.'));
    }
}
