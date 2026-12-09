<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\KycStatus;
use App\Enums\OrganizationRole;
use App\Enums\PayoutAccountType;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\StoreOrganizationRequest;
use App\Http\Requests\Organizer\StorePayoutAccountRequest;
use App\Http\Requests\Organizer\StorePlanChoiceRequest;
use App\Http\Requests\Organizer\StoreVerificationRequest;
use App\Models\Organization;
use App\Models\Plan;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Four-step organizer setup: organization profile, KYC documents, payout
 * account and plan. Each step saves on its own so organizers can leave and
 * come back; the organizer area opens once every step is done.
 */
class OnboardingController extends Controller
{
    private const STEPS = ['organization', 'verification', 'payout', 'plan'];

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
        $reachable = array_slice(self::STEPS, 0, $firstOpenStep === false ? 4 : array_search($firstOpenStep, self::STEPS, true) + 1);
        $step = in_array($requested, $reachable, true) ? $requested : ($firstOpenStep ?: 'plan');

        return Inertia::render('organizer/onboarding', [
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
                'payout_account' => $organization->payoutAccounts()->where('is_default', true)->first()?->only('type', 'account_name', 'display_hint'),
                'plan' => $organization->subscriptions()->latest('id')->first()?->plan?->slug,
            ] : null,
            'defaults' => [
                'email' => $request->user()->email,
                'phone' => $request->user()->phone,
            ],
            'plans' => Plan::available()->get()->map(fn (Plan $plan) => [
                'slug' => $plan->slug,
                'name' => $plan->name,
                'description' => $plan->description,
                'monthly_price' => $plan->monthly_price,
                'per_event_price' => $plan->per_event_price,
                'commission_bps' => $plan->commission_bps,
                'per_ticket_fixed' => $plan->per_ticket_fixed,
                'payout_delay_days' => $plan->payout_delay_days,
            ]),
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

        return redirect()->route('organizer.onboarding', ['step' => 'payout']);
    }

    public function storePayoutAccount(StorePayoutAccountRequest $request): RedirectResponse
    {
        $organization = $request->user()->resolveCurrentOrganization();
        $type = $request->enum('type', PayoutAccountType::class);

        if ($type === PayoutAccountType::Bank) {
            $details = $request->safe()->only('bank_name', 'branch', 'account_number', 'routing_number');
            $hint = "{$details['bank_name']} ••".substr($details['account_number'], -4);
        } else {
            $wallet = PhoneNumber::normalize($request->string('wallet_number'));
            $details = ['wallet_number' => $wallet];
            $hint = ucfirst($type->value).' ••'.substr($wallet, -3);
        }

        DB::transaction(function () use ($organization, $request, $type, $details, $hint) {
            $organization->payoutAccounts()->where('is_default', true)->update(['is_default' => false]);
            $organization->payoutAccounts()->create([
                'type' => $type,
                'account_name' => $request->string('account_name'),
                'details' => $details,
                'display_hint' => $hint,
                'is_default' => true,
            ]);
        });

        activity('organizer')->causedBy($request->user())->performedOn($organization)
            ->withProperties(['account' => $hint])->log('payout_account_added');

        return redirect()->route('organizer.onboarding', ['step' => 'plan']);
    }

    public function storePlan(StorePlanChoiceRequest $request): RedirectResponse
    {
        $organization = $request->user()->resolveCurrentOrganization();
        $plan = Plan::where('slug', $request->string('plan'))->firstOrFail();

        // Monthly paid plans wait for their first payment (Phase 4); until then Starter rates apply.
        $status = $plan->monthly_price > 0 ? SubscriptionStatus::Incomplete : SubscriptionStatus::Active;

        DB::transaction(function () use ($organization, $plan, $status) {
            $organization->subscriptions()
                ->whereIn('status', [SubscriptionStatus::Incomplete, SubscriptionStatus::Active])
                ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

            $organization->subscriptions()->create([
                'plan_id' => $plan->id,
                'status' => $status,
                'current_period_start' => now(),
                'current_period_end' => now()->addMonth(),
            ]);
        });

        $message = $status === SubscriptionStatus::Incomplete
            ? __('You are set up. :plan starts once its first payment is made; Starter rates apply until then.', ['plan' => $plan->name])
            : __('You are set up. You can create events while we verify your documents.');

        return redirect()->route('organizer.dashboard')->with('success', $message);
    }
}
