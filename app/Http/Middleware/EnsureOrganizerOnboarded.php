<?php

namespace App\Http\Middleware;

use App\Models\TicketDeletionRequest;
use App\Support\Admin\AdminMode;
use App\Support\Http\LeaveInertia;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the user's current organization for the organizer area and sends
 * them to onboarding until it is set up. The organization is available as
 * $request->attributes->get('organization') and as the "organization" page prop.
 */
class EnsureOrganizerOnboarded
{
    /**
     * Send an organizer with incomplete setup to onboarding. If a platform admin opened
     * that organization, leave admin mode and return to the staff dashboard instead.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->user()->resolveCurrentOrganization();
        $adminMode = app(AdminMode::class)->isActive($request->user());

        if ($adminMode && ! $organization->hasCompletedOnboarding()) {
            app(AdminMode::class)->stop($request->user());

            return LeaveInertia::redirectTo($request, route('filament.admin.pages.dashboard'));
        }

        if ($organization === null || ! $organization->hasCompletedOnboarding()) {
            return redirect()->route('organizer.onboarding');
        }

        $request->attributes->set('organization', $organization);
        Inertia::share('adminMode', $adminMode ? ['organization' => $organization->name] : null);

        Inertia::share('organization', fn () => [
            'ulid' => $organization->ulid,
            'name' => $organization->name,
            'logo_url' => $organization->logoUrl(),
            'kyc_status' => $organization->kyc_status->value,
            'role' => $request->user()->roleIn($organization)?->value,
            'plan' => $organization->currentPlan()?->name,
            'features' => ['payouts' => config('features.organizer_payouts'), 'billing' => config('features.organizer_billing'), 'refunds' => config('features.refunds')],
            'permissions' => array_map(fn ($permission) => $permission->value, $request->user()->organizationPermissions($organization)),
            'pending_deletion_requests' => $request->user()->can('viewOperations', $organization)
                ? TicketDeletionRequest::where('organization_id', $organization->id)->pending()->count()
                : 0,
        ]);

        return $next($request);
    }
}
