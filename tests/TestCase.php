<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests render the Inertia root view without a Vite build.
        $this->withoutVite();

        // Never let a test reach a real gateway or provider, whatever .env says.
        Http::preventStrayRequests();
    }
}
