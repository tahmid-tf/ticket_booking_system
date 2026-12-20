<?php

namespace App\Http\Middleware;

use App\Support\Admin\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Block changes to credentials, payouts, money and team access while an admin is signed in
 * as another user.
 */
class RestrictWhileImpersonating
{
    /**
     * @var list<string>
     */
    public const BLOCKED_ROUTES = [
        'user-password.update',
        'user-profile-information.update',
        'password.confirm.store',
        'two-factor.*',
        'phone.verify.*',
        'settings.*.update',
        'settings.*.store',
        'settings.*.destroy',
        'organizer.payouts.store',
        'organizer.payouts.account.store',
        'organizer.team.*',
        'organizer.orders.refund',
        'organizer.attendees.message',
    ];

    public function __construct(private Impersonation $impersonation) {}

    /**
     * Allow support staff to view protected pages while impersonating a user, but block
     * changes through the listed routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->impersonation->isImpersonating() && ! $request->isMethodSafe() && $request->routeIs(...self::BLOCKED_ROUTES)) {
            return back()->with('error', __('This is turned off while you are signed in as someone else.'));
        }

        return $next($request);
    }
}
