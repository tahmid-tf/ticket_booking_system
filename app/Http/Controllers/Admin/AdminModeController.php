<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Organizations\OrganizationResource;
use App\Http\Controllers\Controller;
use App\Support\Admin\AdminMode;
use App\Support\Http\LeaveInertia;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * End admin mode for the current organization. The admin stays signed in under their own
 * account throughout the visit.
 */
class AdminModeController extends Controller
{
    /**
     * Leave the organization and go back to its page in the admin panel.
     */
    public function destroy(Request $request, AdminMode $adminMode): Response
    {
        $organization = $adminMode->organization($request->user());
        $adminMode->stop($request->user());

        // The admin panel is not an Inertia page: load it as a full page.
        return LeaveInertia::redirectTo($request, $organization
            ? OrganizationResource::getUrl('view', ['record' => $organization])
            : route('filament.admin.pages.dashboard'));
    }
}
