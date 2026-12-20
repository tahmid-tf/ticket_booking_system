<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires confirmed two-factor authentication (used for the admin panel and
 * sensitive organizer areas).
 */
class EnsureTwoFactorEnabled
{
    /**
     * Send users who still need to pair an authenticator to security settings and remember
     * where they wanted to go.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->hasTwoFactorEnabled()) {
            return redirect()->guest(route('settings.security'))
                ->with('error', __('Turn on two-factor authentication to continue.'));
        }

        return $next($request);
    }
}
