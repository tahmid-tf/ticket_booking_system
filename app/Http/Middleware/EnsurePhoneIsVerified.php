<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePhoneIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        // Shared scanner logins belong to the organizer, who keeps their details up to date.
        if ($request->user() && ! $request->user()->isScannerAccount() && ! $request->user()->hasVerifiedPhone()) {
            // Only remember GET pages; returning to a form POST after verifying would fail.
            return $request->isMethod('GET')
                ? redirect()->guest(route('phone.verify'))
                : redirect()->route('phone.verify');
        }

        return $next($request);
    }
}
