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

        // Block outgoing requests so tests cannot reach a live provider through local settings.
        Http::preventStrayRequests();
    }
}
