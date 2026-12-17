<?php

namespace App\Support\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redirects that may land outside the Inertia app. The admin panel is a
 * separate (Filament) app: following a plain redirect there from an Inertia
 * request shows the panel inside a popup over the old page, so those visits
 * need a full page load.
 */
final class LeaveInertia
{
    public static function redirectTo(Request $request, string $url): Response
    {
        if ($request->header('X-Inertia') && self::isOutsideInertia($url)) {
            return Inertia::location($url);
        }

        return redirect()->to($url);
    }

    /**
     * Where the user was heading before signing in, or else the fallback.
     */
    public static function intended(Request $request, string $fallback): Response
    {
        return self::redirectTo($request, $request->session()->pull('url.intended', $fallback));
    }

    public static function isOutsideInertia(string $url): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path === '/admin' || Str::startsWith($path, '/admin/');
    }
}
