<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use CreatesStaff, RefreshDatabase;

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function pages(): array
    {
        return [
            'support sees the dashboard' => ['support', '/admin', 200],
            'support sees organizations' => ['support', '/admin/organizations', 200],
            'support sees event review' => ['support', '/admin/events', 200],
            'support sees content pages' => ['support', '/admin/pages', 200],
            'support cannot see payouts' => ['support', '/admin/payouts', 403],
            'support cannot see the audit log' => ['support', '/admin/audit-log', 403],
            'support cannot see staff' => ['support', '/admin/staff', 403],
            'finance sees payouts' => ['finance', '/admin/payouts', 200],
            'finance sees refunds' => ['finance', '/admin/refunds', 200],
            'finance cannot see the audit log' => ['finance', '/admin/audit-log', 403],
            'finance cannot see content pages' => ['finance', '/admin/pages', 403],
            'finance cannot see staff' => ['finance', '/admin/staff', 403],
            'admin sees the audit log' => ['admin', '/admin/audit-log', 200],
            'admin sees organizations' => ['admin', '/admin/organizations', 200],
            'admin cannot see staff' => ['admin', '/admin/staff', 403],
            'super admin sees staff' => ['super_admin', '/admin/staff', 200],
            'the old orders section is gone' => ['super_admin', '/admin/orders', 404],
            'the old plans section is gone' => ['super_admin', '/admin/plans', 404],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_staff_role_reaches_only_its_admin_areas(string $role, string $path, int $status): void
    {
        config(['features.admin_money' => true]);
        $this->signInAsStaff($role);

        $this->get($path)->assertStatus($status);
    }

    public function test_payouts_and_refunds_are_hidden_while_switched_off(): void
    {
        config(['features.organizer_payouts' => false, 'features.admin_money' => false]);
        $this->signInAsStaff('super_admin');

        $this->get('/admin/payouts')->assertForbidden();
        $this->get('/admin/refunds')->assertForbidden();
        $this->get('/admin')->assertOk()
            ->assertDontSee('/admin/payouts')
            ->assertDontSee('Refunds to send');
    }

    public function test_payouts_and_refunds_are_in_the_menu_once_switched_on(): void
    {
        config(['features.admin_money' => true]);
        $this->signInAsStaff('super_admin');

        $this->get('/admin')->assertOk()
            ->assertSee('/admin/payouts')
            ->assertSee('Refunds to send');
    }
}
