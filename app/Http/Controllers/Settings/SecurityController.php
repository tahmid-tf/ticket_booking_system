<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Password and two-factor settings. The route sits behind password
 * confirmation, so the setup key and recovery codes can be shown here.
 */
class SecurityController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $hasSecret = $user->two_factor_secret !== null;

        return Inertia::render('settings/security', [
            'twoFactor' => [
                'enabled' => $hasSecret,
                'confirmed' => $user->hasTwoFactorEnabled(),
                'qrSvg' => $hasSecret && ! $user->hasTwoFactorEnabled() ? $user->twoFactorQrCodeSvg() : null,
                'setupKey' => $hasSecret && ! $user->hasTwoFactorEnabled() ? decrypt($user->two_factor_secret) : null,
                'recoveryCodes' => $user->hasTwoFactorEnabled() ? $user->recoveryCodes() : [],
            ],
            'hasPassword' => $user->password !== null,
        ]);
    }
}
