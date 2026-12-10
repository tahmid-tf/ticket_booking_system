<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContentPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_published_page_renders_its_markdown_with_raw_html_escaped(): void
    {
        Page::factory()->create(['slug' => 'refund-policy', 'title' => 'Refund policy', 'body' => "## When you get money back\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1))"]);

        $this->get(route('pages.show', 'refund-policy'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pages/show')
                ->where('page.title', 'Refund policy')
                ->where('page.html', fn (string $html) => str_contains($html, '<h2>When you get money back</h2>')
                    && str_contains($html, '&lt;script&gt;')
                    && ! str_contains($html, 'javascript:'))
                ->where('footer_pages.0.slug', 'refund-policy'));
    }

    public function test_bangla_visitors_get_the_bangla_text_when_there_is_one(): void
    {
        Page::factory()->create(['slug' => 'about', 'title' => 'About', 'title_bn' => 'আমাদের কথা', 'body' => 'English', 'body_bn' => 'বাংলা লেখা']);

        $this->withSession(['locale' => 'bn'])->get(route('pages.show', 'about'))
            ->assertInertia(fn (Assert $page) => $page->where('page.title', 'আমাদের কথা')->where('page.html', fn (string $html) => str_contains($html, 'বাংলা লেখা')));
    }

    public function test_a_draft_page_is_not_found(): void
    {
        Page::factory()->draft()->create(['slug' => 'secret']);

        $this->get(route('pages.show', 'secret'))->assertNotFound();
    }

    public function test_the_home_page_shows_the_banner_only_inside_its_window(): void
    {
        Banner::factory()->create(['title' => 'Old news', 'ends_at' => now()->subDay()]);
        Banner::factory()->create(['title' => 'Coming soon', 'starts_at' => now()->addDay()]);
        Banner::factory()->create(['title' => 'Eid tickets are live', 'starts_at' => now()->subHour(), 'link_url' => '/events']);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('banner.title', 'Eid tickets are live')->where('banner.url', '/events'));
    }
}
