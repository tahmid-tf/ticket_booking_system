<?php

namespace App\Http\Controllers\Auth;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Rules\BangladeshPhone;
use App\Support\Access\HomeAfterSignIn;
use App\Support\Http\LeaveInertia;
use App\Support\PhoneNumber;
use App\Support\PhoneOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Verify the account's phone number by SMS. Users can correct the number while
 * verification is still pending.
 */
class PhoneVerificationController extends Controller
{
    public function show(Request $request): Response|SymfonyResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedPhone()) {
            return LeaveInertia::intended($request, HomeAfterSignIn::url($user));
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

    /**
     * Correct a mistyped number before it is confirmed. A confirmed number cannot be changed here.
     */
    public function update(Request $request, PhoneOtp $otp): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasVerifiedPhone(), 403);

        $request->merge(['phone' => PhoneNumber::normalize($request->string('phone')) ?? $request->input('phone')]);
        $validated = $request->validate([
            'phone' => ['required', 'string', new BangladeshPhone, Rule::unique(User::class)->ignore($user->id)],
        ], [
            'phone.unique' => __('This number already has an account. Sign in instead.'),
        ]);

        DB::transaction(function () use ($user, $validated, $otp) {
            // The organization created at sign-up took the same number as its contact.
            $user->organizations()->wherePivot('role', OrganizationRole::Owner)->where('phone', $user->phone)->get()
                ->each(fn (Organization $organization) => $organization->update(['phone' => $validated['phone']]));
            $user->update(['phone' => $validated['phone']]);

            $otp->send($validated['phone'], PhoneOtp::PURPOSE_VERIFY);
        });

        return back()->with('status', 'code-sent');
    }

    /**
     * Confirm the number on the account and resume the page the user was trying to reach
     * before verification.
     */
    public function store(Request $request, PhoneOtp $otp): SymfonyResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);

        $user = $request->user();

        if (! $otp->verify($user->phone, PhoneOtp::PURPOSE_VERIFY, $request->string('code'))) {
            throw ValidationException::withMessages(['code' => __('That code is wrong or has expired.')]);
        }

        $user->markPhoneVerified();

        $request->session()->flash('success', __('Your phone number is verified.'));

        return LeaveInertia::intended($request, HomeAfterSignIn::url($user));
    }
}
