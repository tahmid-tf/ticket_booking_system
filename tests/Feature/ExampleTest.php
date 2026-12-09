<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_home_page_renders_with_shared_props(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('home', shouldExist: false)
                ->where('brand.name', config('brand.name'))
                ->where('locale', 'en')
                ->has('locales.bn')
            );
    }
}
