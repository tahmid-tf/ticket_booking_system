<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Organizations\OrganizationResource;
use App\Http\Controllers\Controller;
use App\Support\Admin\AdminMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminModeController extends Controller
{
    /**
     * Leave the organization and go back to its page in the admin panel.
     */
    public function destroy(Request $request, AdminMode $adminMode): RedirectResponse
    {
        $organization = $adminMode->organization($request->user());
        $adminMode->stop($request->user());

        return redirect()->to($organization
            ? OrganizationResource::getUrl('view', ['record' => $organization])
            : route('filament.admin.pages.dashboard'));
    }
}
