<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\PhoneNumber;
use App\Support\PhoneOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PhoneVerificationController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedPhone()) {
            return redirect()->intended(route('home'));
        }

        return Inertia::render('auth/verify-phone', [
            'phone' => $user->phone ? PhoneNumber::mask($user->phone) : null,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function send(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $otp->send($request->user()->phone, PhoneOtp::PURPOSE_VERIFY, 'code');

        return back()->with('status', 'code-sent');
    }

    public function store(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);

        $user = $request->user();

        if (! $otp->verify($user->phone, PhoneOtp::PURPOSE_VERIFY, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('That code is wrong or has expired.')]);
        }

        $user->forceFill(['phone_verified_at' => now()])->save();

        return redirect()->intended(route('home'))->with('success', __('Your phone number is verified.'));
    }
}
