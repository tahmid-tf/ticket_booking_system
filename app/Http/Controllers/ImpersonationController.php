<?php

namespace App\Http\Controllers;

use App\Support\Admin\Impersonation;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * End a support session that switched accounts. The original admin identity comes from
 * the session.
 */
class ImpersonationController extends Controller
{
    /**
     * Switch back to the admin account and return to the admin panel (a full page load: it is not an Inertia page).
     */
    public function stop(Impersonation $impersonation): Response
    {
        abort_if($impersonation->stop() === null, 403);

        return Inertia::location(url('/admin'));
    }
}
