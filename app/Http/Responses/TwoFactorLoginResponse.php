<?php

namespace App\Http\Responses;

use App\Support\Access\HomeAfterSignIn;
use App\Support\Http\LeaveInertia;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * After the two-factor step, go to the page the user asked for, or else their own dashboard.
 */
class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        return $request->wantsJson()
            ? response()->noContent()
            : LeaveInertia::intended($request, HomeAfterSignIn::url($request->user()));
    }
}
