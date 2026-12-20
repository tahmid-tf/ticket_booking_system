<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterOrganizerRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Create the organizer account and collect verification documents together. Send the
 * documents for review once the organizer verifies their phone by SMS.
 */
class OrganizerRegistrationController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('organizer.dashboard');
        }

        return Inertia::render('auth/register-organizer');
    }

    /**
     * Save the owner, organization and documents together. Sign the owner in after the
     * transaction so phone verification can continue in the same session.
     */
    public function store(RegisterOrganizerRequest $request): RedirectResponse
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                ...$request->safe()->only('name', 'phone', 'email'),
                'locale' => app()->getLocale(),
                'password' => $request->validated('password'),
            ]);

            $organization = Organization::createOwnedBy($user, [
                'name' => $request->validated('organization_name'),
                'slug' => Organization::uniqueSlug($request->validated('organization_name')),
                'email' => $user->email,
                'phone' => $user->phone,
            ]);
            $organization->saveKycDetails($request->validated());

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();
        redirect()->setIntendedUrl(route('organizer.dashboard'));

        return redirect()->route('phone.verify');
    }
}
