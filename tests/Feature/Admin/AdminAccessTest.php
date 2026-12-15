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
            'support sees orders' => ['support', '/admin/orders', 200],
            'support sees SMS logs' => ['support', '/admin/sms-logs', 200],
            'support sees scanner history' => ['support', '/admin/scan-logs', 200],
            'finance cannot see scanner history' => ['finance', '/admin/scan-logs', 403],
            'support sees content pages' => ['support', '/admin/pages', 200],
            'support cannot see payouts' => ['support', '/admin/payouts', 403],
            'support cannot see the audit log' => ['support', '/admin/activity-logs', 403],
            'support cannot see staff' => ['support', '/admin/staff', 403],
            'finance sees payouts' => ['finance', '/admin/payouts', 200],
            'finance sees refunds' => ['finance', '/admin/refunds', 200],
            'finance cannot see content pages' => ['finance', '/admin/pages', 403],
            'finance cannot see staff' => ['finance', '/admin/staff', 403],
            'admin sees the audit log' => ['admin', '/admin/activity-logs', 200],
            'admin cannot see staff' => ['admin', '/admin/staff', 403],
            'super admin sees staff' => ['super_admin', '/admin/staff', 200],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_staff_role_reaches_only_its_admin_areas(string $role, string $path, int $status): void
    {
        $this->signInAsStaff($role);

        $this->get($path)->assertStatus($status);
    }
}
