<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\BangladeshPhone;
use App\Support\Access\HomeAfterSignIn;
use App\Support\Http\LeaveInertia;
use App\Support\PhoneNumber;
use App\Support\PhoneOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Passwordless sign-in with a code sent by SMS. Accounts with two-factor
 * authentication still go through the authenticator challenge afterwards.
 */
class OtpLoginController extends Controller
{
    public function send(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $request->validate(['phone' => ['required', 'string', new BangladeshPhone]]);

        $phone = PhoneNumber::normalize($request->string('phone'));

        if (! User::where('phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('No account uses this number yet. Create one to continue.')]);
        }

        $otp->send($phone, PhoneOtp::PURPOSE_LOGIN);

        return back()->with('status', 'code-sent');
    }

    /**
     * A valid SMS code proves ownership of the phone. If the account also uses an
     * authenticator, keep the login pending until that challenge succeeds.
     */
    public function store(Request $request, PhoneOtp $otp): SymfonyResponse
    {
        $request->validate([
            'phone' => ['required', 'string', new BangladeshPhone],
            'code' => ['required', 'digits:6'],
        ]);

        $phone = PhoneNumber::normalize($request->string('phone'));
        $user = User::where('phone', $phone)->first();

        if ($user === null || ! $otp->verify($phone, PhoneOtp::PURPOSE_LOGIN, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('That code is wrong or has expired.')]);
        }

        // Receiving the code proves the user controls this number.
        if ($user->phone_verified_at === null) {
            $user->markPhoneVerified();
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => $request->boolean('remember')]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return LeaveInertia::intended($request, HomeAfterSignIn::url($user));
    }
}
