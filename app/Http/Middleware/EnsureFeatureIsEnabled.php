<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides the pages of a feature that is switched off in config/features.php.
 */
class EnsureFeatureIsEnabled
{
    /**
     * Return a 404 when a feature is off so a saved link cannot open a page hidden from
     * navigation.
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless((bool) config("features.{$feature}"), 404);

        return $next($request);
    }
}
