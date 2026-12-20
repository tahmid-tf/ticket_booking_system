<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out anyone whose account was frozen while they were signed in.
 */
class LogOutFrozenAccounts
{
    /**
     * Check existing sessions on each request so freezing an account also signs out a user
     * who logged in before the freeze.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isFrozen()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['login' => __('This account is frozen. Ask your organizer to unfreeze it.')]);
        }

        return $next($request);
    }
}
