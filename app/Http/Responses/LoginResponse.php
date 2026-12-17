<?php

namespace App\Http\Responses;

use App\Support\Access\HomeAfterSignIn;
use App\Support\Http\LeaveInertia;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a password sign-in, go to the page the user asked for, or else their own dashboard.
 */
class LoginResponse implements LoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : LeaveInertia::intended($request, HomeAfterSignIn::url($request->user()));
    }
}
