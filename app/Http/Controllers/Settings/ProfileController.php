<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Send the signed-in user's contact details and language to the profile form. Fortify
 * handles submitted changes.
 */
class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'profile' => $request->user()->only('name', 'email', 'phone', 'locale'),
        ]);
    }
}
