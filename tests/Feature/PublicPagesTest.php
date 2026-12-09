<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pages still on mock data (seat picker, checkout, tickets) plus the shells of
 * the discovery pages. Discovery behaviour lives in tests/Feature/Discovery.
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
            'seats' => ['/events/stand-up-dhaka-live/seats', 'events/seats'],
            'checkout' => ['/checkout/winter-sound-festival', 'checkout/show'],
            'success' => ['/checkout/winter-sound-festival/success', 'checkout/success'],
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

    public function test_checkout_receives_ticket_and_seat_selection(): void
    {
        $this->get('/checkout/winter-sound-festival?tickets[ga]=2&tickets[vip]=1')
            ->assertInertia(fn (Assert $page) => $page
                ->where('slug', 'winter-sound-festival')
                ->where('tickets', ['ga' => '2', 'vip' => '1'])
                ->where('seats', null)
            );

        $this->get('/checkout/stand-up-dhaka-live?seats=A1,A2')
            ->assertInertia(fn (Assert $page) => $page->where('seats', 'A1,A2')->where('tickets', []));
    }
}
