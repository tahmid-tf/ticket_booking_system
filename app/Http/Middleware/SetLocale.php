<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the UI locale from the session, then the browser, then the app default.
 */
class SetLocale
{
    /**
     * A language picked in this session takes priority over the account preference. Consult
     * the browser only when both are missing.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('brand.locales'));

        $locale = $request->session()->get('locale')
            ?? $request->user()?->locale
            ?? $request->getPreferredLanguage($supported)
            ?? config('app.locale');

        if (in_array($locale, $supported, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
