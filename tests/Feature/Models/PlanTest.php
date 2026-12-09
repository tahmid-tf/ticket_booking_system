<?php

namespace Tests\Feature\Models;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlanTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{int, int}>
     */
    public static function attendeeRates(): array
    {
        return [
            'first band lower edge' => [0, 600],
            'first band upper edge' => [500, 600],
            'second band lower edge' => [501, 550],
            'second band upper edge' => [2000, 550],
            'open-ended top band' => [50000, 450],
        ];
    }

    #[DataProvider('attendeeRates')]
    public function test_commission_rate_follows_the_attendee_tier(int $attendees, int $expectedBps): void
    {
        $plan = $this->tieredPlan();

        $this->assertSame($expectedBps, $plan->commissionBpsFor($attendees));
    }

    public function test_commission_rate_falls_back_to_base_rate_without_a_matching_tier(): void
    {
        $plan = Plan::factory()->create(['commission_bps' => 400]);
        $plan->commissionTiers()->create(['min_attendees' => 1000, 'max_attendees' => null, 'commission_bps' => 300]);

        $this->assertSame(400, $plan->commissionBpsFor(200));
    }

    public function test_available_scope_hides_private_and_inactive_plans(): void
    {
        $public = Plan::factory()->create();
        Plan::factory()->create(['is_public' => false]);
        Plan::factory()->create(['is_active' => false]);

        $this->assertSame([$public->id], Plan::available()->pluck('id')->all());
    }

    private function tieredPlan(): Plan
    {
        $plan = Plan::factory()->create(['commission_bps' => 600]);
        $plan->commissionTiers()->createMany([
            ['min_attendees' => 0, 'max_attendees' => 500, 'commission_bps' => 600],
            ['min_attendees' => 501, 'max_attendees' => 2000, 'commission_bps' => 550],
            ['min_attendees' => 2001, 'max_attendees' => 10000, 'commission_bps' => 500],
            ['min_attendees' => 10001, 'max_attendees' => null, 'commission_bps' => 450],
        ]);

        return $plan;
    }
}
