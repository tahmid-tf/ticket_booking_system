<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers, including a Content Security Policy that lets
 * scripts run only from this site (with a per-request nonce for the few
 * inline ones) and the services the app actually uses.
 */
class SecurityHeaders
{
    /** Areas built on Livewire/Alpine, which needs inline and eval'd scripts. */
    private const LIVEWIRE_AREAS = ['admin', 'admin/*', 'livewire/*', 'livewire-*', 'horizon', 'horizon/*'];

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => $this->permissionsPolicy($request),
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Content-Security-Policy' => $this->contentSecurityPolicy($request, $nonce),
        ];

        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function permissionsPolicy(Request $request): string
    {
        // The gate scanner needs the camera; the home page asks for location to find nearby events.
        $camera = $request->is('scan', 'scan/*') ? 'camera=(self)' : 'camera=()';

        return implode(', ', [$camera, 'geolocation=(self)', 'microphone=()', 'payment=()', 'usb=()', 'interest-cohort=()']);
    }

    private function contentSecurityPolicy(Request $request, string $nonce): string
    {
        $livewire = $request->is(...self::LIVEWIRE_AREAS);
        $hot = $this->viteDevOrigins();
        $assets = $this->origin(config('app.asset_url'));
        $media = $this->origin(config('filesystems.disks.'.config('media-library.disk_name', 'public').'.url'));

        $scripts = $livewire
            ? ["'self'", "'unsafe-inline'", "'unsafe-eval'"]
            : ["'self'", "'nonce-{$nonce}'", 'https://challenges.cloudflare.com', ...$this->analyticsOrigins()];

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => [...$scripts, $assets, ...$hot],
            // React and Leaflet set inline style attributes.
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net', $assets, ...$hot],
            'font-src' => ["'self'", 'data:', 'https://fonts.bunny.net', $assets],
            'img-src' => ["'self'", 'data:', 'blob:', 'https://*.tile.openstreetmap.org', $assets, $media],
            'connect-src' => ["'self'", ...$this->realtimeOrigins(), $this->origin(config('services.sentry_browser.dsn')), ...$this->analyticsOrigins(), ...$hot, ...$this->websocketOf($hot)],
            // The event wizard previews pasted Google Maps links.
            'frame-src' => ['https://challenges.cloudflare.com', 'https://www.google.com'],
            'worker-src' => ["'self'", 'blob:'],
            'manifest-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        if ($request->isSecure()) {
            $directives['upgrade-insecure-requests'] = [];
        }

        return collect($directives)
            ->map(fn (array $sources, string $directive) => trim($directive.' '.implode(' ', array_unique(array_filter($sources)))))
            ->implode('; ');
    }

    /**
     * @return list<string>
     */
    private function viteDevOrigins(): array
    {
        if (! Vite::isRunningHot()) {
            return [];
        }

        $origin = $this->origin(trim((string) file_get_contents(public_path('hot'))));

        return array_values(array_filter([$origin]));
    }

    /**
     * @param  list<string>  $origins
     * @return list<string>
     */
    private function websocketOf(array $origins): array
    {
        return array_map(fn (string $origin) => preg_replace('#^http#', 'ws', $origin), $origins);
    }

    /**
     * @return list<string>
     */
    private function realtimeOrigins(): array
    {
        $host = config('broadcasting.connections.reverb.options.host');

        if (config('broadcasting.default') !== 'reverb' || blank($host)) {
            return [];
        }

        $scheme = config('broadcasting.connections.reverb.options.scheme', 'https') === 'https' ? 'wss' : 'ws';
        $port = config('broadcasting.connections.reverb.options.port');

        return ["{$scheme}://{$host}".($port ? ":{$port}" : '')];
    }

    /**
     * @return list<string>
     */
    private function analyticsOrigins(): array
    {
        return array_values(array_filter([$this->origin(config('services.analytics.script_url'))]));
    }

    private function origin(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
