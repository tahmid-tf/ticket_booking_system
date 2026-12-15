<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Every route that is not deliberately public must turn a guest away.
 * A new route fails this test until it is protected or added to the allowlist.
 */
class RouteAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Routes anyone may open. Ticket and order links are protected by a signed token in the URL;
     * checkout by the buyer's session; webhooks by the gateway signature.
     *
     * @var list<string>
     */
    private const PUBLIC_ROUTE_NAMES = [
        'home', 'events.index', 'events.show', 'events.seats', 'events.queue', 'events.queue.join', 'events.queue.status',
        'checkout.store', 'checkout.show', 'checkout.cancel', 'checkout.details', 'checkout.otp.send', 'checkout.otp.verify',
        'checkout.pay', 'checkout.promo', 'checkout.promo.destroy',
        'orders.show', 'orders.tickets', 'orders.tickets.pdf',
        'tickets.index', 'tickets.show', 'tickets.pdf', 'tickets.wallet.apple', 'tickets.wallet.google',
        'tickets.find.send', 'tickets.find.cancel', 'tickets.clear', 'tickets.find.verify', 'tickets.resend', 'tickets.transfer',
        'payments.sandbox.show', 'payments.sandbox.complete', 'payments.return', 'payments.webhook', 'webhooks.brevo',
        'organizers.show', 'pages.show', 'pricing', 'pricing.calculate', 'locale.update', 'invitations.show',
        'robots', 'sitemap', 'scan', 'styleguide',
        'login', 'login.store', 'register', 'register.store', 'organizer.register', 'organizer.register.store', 'password.request', 'password.email', 'password.reset', 'password.update',
        'two-factor.login', 'two-factor.login.store', 'otp.login', 'otp.send', 'sanctum.csrf-cookie',
    ];

    /** URI prefixes owned by packages, tested by those packages (channel authorization has its own test). */
    private const PACKAGE_PREFIXES = ['_boost', '_inertia', 'livewire', 'sanctum', 'storage', 'up', 'filament', 'broadcasting'];

    public function test_every_non_public_route_turns_a_guest_away(): void
    {
        $checked = 0;
        $answered = [];

        foreach (Route::getRoutes() as $route) {
            if ($this->isPublic($route)) {
                continue;
            }

            $method = collect($route->methods())->reject(fn (string $method) => $method === 'HEAD')->first();
            $uri = '/'.ltrim(preg_replace('/\{[^}]+\}/', '01ARZ3NDEKTSV4RRFFQ69G5FAV', $route->uri()), '/');

            $response = $this->call($method, $uri, [], [], [], ['HTTP_ACCEPT' => Str::startsWith($route->uri(), 'api/') ? 'application/json' : 'text/html']);
            $status = $response->getStatusCode();
            $refused = in_array($status, [401, 403, 404, 405], true)
                || ($response->isRedirect() && Str::contains((string) $response->headers->get('Location'), ['/login', '/two-factor']));

            if (! $refused) {
                $answered[] = "{$method} {$uri} ({$route->getName()}) answered {$status}";
            }

            $checked++;
        }

        $this->assertSame([], $answered, 'These routes answer guests. Protect them or add them to the public allowlist.');

        $this->assertGreaterThan(80, $checked);
    }

    private function isPublic(RoutingRoute $route): bool
    {
        if (in_array($route->getName(), self::PUBLIC_ROUTE_NAMES, true)) {
            return true;
        }

        $uri = $route->uri();

        foreach (self::PACKAGE_PREFIXES as $prefix) {
            if ($uri === $prefix || Str::startsWith($uri, [$prefix.'/', $prefix.'-'])) {
                return true;
            }
        }

        return false;
    }
}
