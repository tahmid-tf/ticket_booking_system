<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\Audit\AuditActions;
use App\Support\Audit\AuditTrail;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records every successful change made in the organizer area, by the team or
 * by a platform admin in admin mode. Refused and invalid requests change
 * nothing, so they are not recorded.
 */
class RecordAuditTrail
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || ! $this->succeeded($request, $response)) {
            return $response;
        }

        $route = $request->route()?->getName();
        $organization = $request->attributes->get('organization');

        if ($route === null || ! $organization instanceof Organization || $request->user() === null || in_array($route, AuditActions::SKIPPED, true)) {
            return $response;
        }

        AuditTrail::record($organization, $request->user(), $route, $this->subject($request), $request->all());

        return $response;
    }

    private function succeeded(Request $request, Response $response): bool
    {
        if ($response->getStatusCode() >= 400) {
            return false;
        }

        if (! $request->hasSession()) {
            return true;
        }

        $errors = $request->session()->get('errors');

        return ! ($errors !== null && $errors->any()) && ! $request->session()->has('error');
    }

    /**
     * The most specific model in the URL: a ticket over its order, a gate over its event.
     */
    private function subject(Request $request): ?Model
    {
        $models = array_filter($request->route()?->parameters() ?? [], fn ($parameter) => $parameter instanceof Model);

        return $models === [] ? null : end($models);
    }
}
