<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'profile' => $request->user()->only('name', 'email', 'phone', 'locale'),
        ]);
    }
}
