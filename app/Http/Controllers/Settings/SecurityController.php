<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Password and two-factor settings. The page sits behind password
 * confirmation, so the setup key and recovery codes can be shown here.
 * Accounts without a password only see the form to set one.
 */
class SecurityController extends Controller
{
    /**
     * Distinguish an authenticator setup in progress from a confirmed one. Show the QR code
     * only while the user still needs to pair the device.
     */
    public function show(Request $request): Response
    {
        $user = $request->user();

        if ($user->password === null) {
            return Inertia::render('settings/security', ['twoFactor' => null, 'hasPassword' => false]);
        }

        $hasSecret = $user->two_factor_secret !== null;

        return Inertia::render('settings/security', [
            'twoFactor' => [
                'enabled' => $hasSecret,
                'confirmed' => $user->hasTwoFactorEnabled(),
                'qrSvg' => $hasSecret && ! $user->hasTwoFactorEnabled() ? $user->twoFactorQrCodeSvg() : null,
                'setupKey' => $hasSecret && ! $user->hasTwoFactorEnabled() ? decrypt($user->two_factor_secret) : null,
                'recoveryCodes' => $user->hasTwoFactorEnabled() ? $user->recoveryCodes() : [],
            ],
            'hasPassword' => true,
        ]);
    }

    /**
     * First password for an account created without one. Changing it later needs the current password.
     */
    public function storePassword(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->password !== null, 403);

        $validated = $request->validate(['password' => ['required', 'string', Password::default(), 'confirmed']]);

        $user->forceFill(['password' => $validated['password']])->save();
        $request->session()->passwordConfirmed();

        return redirect()->route('settings.security')->with('success', __('Password saved. You can now sign in with it too.'));
    }
}
