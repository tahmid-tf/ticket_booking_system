<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Static pages, pages still on mock data (tickets) and the shells of the
 * discovery pages. Discovery lives in tests/Feature/Discovery, checkout in tests/Feature/Checkout.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'home' => ['/', 'home'],
            'browse' => ['/events', 'events/index'],
            'tickets' => ['/tickets', 'tickets/index'],
            'pricing' => ['/pricing', 'pricing'],
            'styleguide' => ['/styleguide', 'styleguide'],
        ];
    }

    #[DataProvider('pages')]
    public function test_page_renders_its_component(string $url, string $component): void
    {
        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($component));
    }

    public function test_browse_passes_only_known_filters(): void
    {
        $this->get('/events?q=jazz&city=dhaka&category=concerts&when=week&price=free&evil=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters', [
                    'q' => 'jazz',
                    'city' => 'dhaka',
                    'category' => 'concerts',
                    'when' => 'week',
                    'price' => 'free',
                ])
            );
    }
}
