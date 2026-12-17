<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_a_nonce_based_csp_that_matches_the_inline_scripts(): void
    {
        $response = $this->get(route('home'))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]+)'/", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);

        preg_match("/'nonce-([A-Za-z0-9]+)'/", $csp, $matches);
        $this->assertStringContainsString('<script nonce="'.$matches[1].'"', $response->getContent(), 'The theme script must carry the CSP nonce.');
    }

    public function test_each_request_gets_a_fresh_nonce(): void
    {
        $first = $this->get(route('home'))->headers->get('Content-Security-Policy');
        $second = $this->get(route('home'))->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }

    public function test_only_our_own_pages_may_use_the_camera(): void
    {
        $this->assertStringContainsString('camera=(self)', $this->get(route('home'))->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('camera=(self)', $this->get(route('scan'))->headers->get('Permissions-Policy'));
    }

    public function test_the_admin_panel_gets_a_policy_livewire_can_run_under(): void
    {
        $csp = $this->get('/admin')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' 'unsafe-eval'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    public function test_hsts_is_only_sent_over_https_in_production(): void
    {
        $this->get(route('home'))->assertHeaderMissing('Strict-Transport-Security');

        $this->app['env'] = 'production';
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
