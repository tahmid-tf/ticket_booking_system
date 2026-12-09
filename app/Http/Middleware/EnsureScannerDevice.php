<?php

namespace App\Http\Middleware;

use App\Models\ScannerDevice;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scanner API calls must come from a registered, unrevoked gate device token
 * (not a user session), so a lost phone can be cut off on its own.
 */
class EnsureScannerDevice
{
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
