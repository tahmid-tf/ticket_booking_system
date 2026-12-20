<?php

namespace App\Http\Middleware;

use App\Models\ScannerDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Require a registered device token for scanner requests. Revoking one lost device leaves
 * the staff account and other scanners usable.
 */
class EnsureScannerDevice
{
    /**
     * Reject revoked devices and tokens without scanning access. Update the last-seen time
     * at most once a minute to limit writes during busy check-in periods.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user();

        if (! $device instanceof ScannerDevice || $device->isRevoked() || ! $device->tokenCan('scan')) {
            return response()->json(['message' => 'This scanner is not registered or was revoked.'], 401);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
