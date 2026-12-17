<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminHeaderTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    public function test_the_header_shows_the_section_title_and_the_light_dark_button(): void
    {
        $this->signInAsStaff('admin');

        $this->get('/admin/organizations')->assertOk()
            ->assertSee('class="fi-admin-topbar-title"', false)
            ->assertSeeInOrder(['fi-admin-topbar-title', '>Organizations</h1>'], false)
            ->assertSee('class="fi-admin-theme-toggle"', false);

        $this->get('/admin')->assertOk()->assertSeeInOrder(['fi-admin-topbar-title', '>Dashboard</h1>'], false);
        $this->get('/admin/audit-log')->assertOk()->assertSeeInOrder(['fi-admin-topbar-title', '>Audit log</h1>'], false);
    }

    public function test_the_profile_menu_links_to_the_account_security_page(): void
    {
        $this->signInAsStaff('admin');

        $this->get('/admin')->assertOk()
            ->assertSee('Account security')
            ->assertSee('href="'.route('settings.security').'"', false);
    }

    public function test_the_dashboard_has_no_welcome_card(): void
    {
        $this->signInAsStaff('admin');

        $this->get('/admin')->assertOk()->assertDontSee('fi-account-widget', false);
    }

    public function test_the_light_dark_choice_is_shared_with_the_organizer_panel(): void
    {
        $this->signInAsStaff('admin');

        $page = $this->get('/admin')->assertOk()->getContent();

        $this->assertStringContainsString("localStorage.setItem('filament:theme:mode'", $page);
        $this->assertLessThan(strpos($page, 'loadDarkMode'), strpos($page, "localStorage.setItem('filament:theme:mode'"), 'The shared choice must be copied before Filament reads its own.');
    }
}
