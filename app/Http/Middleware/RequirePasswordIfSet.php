<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;

/**
 * Asks for the password like "password.confirm", but lets accounts that never
 * set one through: they come here to set it.
 */
class RequirePasswordIfSet extends RequirePassword
{
    /**
     * Let users who registered by SMS set their first password. Once a password exists, the
     * usual confirmation timeout applies.
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        if ($request->user()->password === null) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}
