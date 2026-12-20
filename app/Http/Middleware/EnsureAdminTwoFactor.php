<?php

namespace App\Http\Middleware;

use App\Models\PlatformSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel requires two-factor sign-in unless a super admin has
 * switched that off in Settings → Security.
 */
class EnsureAdminTwoFactor
{
    public function __construct(private EnsureTwoFactorEnabled $twoFactor) {}

    /**
     * Apply the platform requirement before running the same two-factor check used by
     * protected organizer pages.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! PlatformSetting::adminTwoFactorRequired()) {
            return $next($request);
        }

        return $this->twoFactor->handle($request, $next);
    }
}
