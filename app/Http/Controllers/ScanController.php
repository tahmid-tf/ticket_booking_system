<?php

namespace App\Http\Controllers;

use App\Models\ScannerDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Keep the scanner page available offline and after sign-out. Registering a new device still
 * requires a signed-in team member.
 */
class ScanController extends Controller
{
    public function show(Request $request): Response
    {
        $organization = $request->user()?->resolveCurrentOrganization();

        return Inertia::render('scan/index', [
            'organization' => $organization && $request->user()->can('useScanner', $organization) ? ['name' => $organization->name] : null,
        ]);
    }

    /**
     * Issue a separate token for this gate device so staff can revoke its access without
     * changing the user's login.
     */
    public function register(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('organization');
        abort_unless($request->user()->can('useScanner', $organization), 403);

        $validated = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $device = ScannerDevice::create([
            'organization_id' => $organization->id,
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'platform' => 'pwa',
            'last_seen_at' => now(),
        ]);

        activity('scanning')->causedBy($request->user())->performedOn($device)->log('scanner_registered');

        return response()->json([
            'token' => $device->createToken('scanner', ['scan'])->plainTextToken,
            'device' => ['ulid' => $device->ulid, 'name' => $device->name],
            'organization' => $organization->name,
        ], 201);
    }
}
