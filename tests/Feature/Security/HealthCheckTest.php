<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_check_is_up_when_services_respond(): void
    {
        $this->getJson('/up')->assertOk()->assertExactJson(['status' => 'up']);
    }

    public function test_health_check_fails_without_leaking_the_error_when_the_cache_is_down(): void
    {
        config([
            'app.debug' => false,
            'cache.default' => 'redis',
            'database.redis.default.host' => '192.0.2.1',
            'database.redis.default.port' => 1,
            'database.redis.options.timeout' => 0.2,
            'database.redis.default.timeout' => 0.2,
        ]);

        $response = $this->get('/up')->assertStatus(500);

        $response->assertSee('Application experiencing problems');
        $response->assertDontSee('192.0.2.1');
    }
}
