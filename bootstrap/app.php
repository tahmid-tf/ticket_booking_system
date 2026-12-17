<?php

use App\Http\Middleware\EnsureFeatureIsEnabled;
use App\Http\Middleware\EnsureOrganizerOnboarded;
use App\Http\Middleware\EnsurePhoneIsVerified;
use App\Http\Middleware\EnsureScannerDevice;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogOutFrozenAccounts;
use App\Http\Middleware\RecordAuditTrail;
use App\Http\Middleware\RequirePasswordIfSet;
use App\Http\Middleware\RestrictWhileImpersonating;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            SetLocale::class,
            LogOutFrozenAccounts::class,
            RestrictWhileImpersonating::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Gateways sign their webhooks; they cannot send our CSRF token.
        $middleware->validateCsrfTokens(except: ['webhooks/*']);

        $middleware->alias([
            'phone.verified' => EnsurePhoneIsVerified::class,
            'password.confirm-if-set' => RequirePasswordIfSet::class,
            'two-factor' => EnsureTwoFactorEnabled::class,
            'feature' => EnsureFeatureIsEnabled::class,
            'organizer' => EnsureOrganizerOnboarded::class,
            'audit' => RecordAuditTrail::class,
            'scanner.device' => EnsureScannerDevice::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Reports to Sentry only when SENTRY_LARAVEL_DSN is set.
        Integration::handles($exceptions);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
