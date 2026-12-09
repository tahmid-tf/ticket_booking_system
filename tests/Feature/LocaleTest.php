<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_switching_to_bangla_persists_and_shares_translations(): void
    {
        $this->post('/locale/bn')->assertRedirect();

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'bn')
                ->where('translations.Browse events', 'ইভেন্ট দেখুন')
            );
    }

    public function test_browser_language_is_used_when_no_choice_was_made(): void
    {
        $this->get('/', ['Accept-Language' => 'bn-BD,bn;q=0.9'])
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->post('/locale/fr')->assertNotFound();
    }
}
