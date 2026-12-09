<?php

namespace Tests\Feature\Seeders;

use App\Models\Event;
use App\Models\Plan;
use App\Models\Seat;
use App\Models\TaxRule;
use Database\Seeders\BillingSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_seeder_creates_tiered_plans_and_vat_and_can_rerun(): void
    {
        $this->seed(BillingSeeder::class);
        $this->seed(BillingSeeder::class);

        $starter = Plan::where('slug', 'starter')->firstOrFail();

        $this->assertSame(['starter', 'growth', 'pro', 'pay-per-event'], Plan::available()->pluck('slug')->all());
        $this->assertCount(4, $starter->commissionTiers);
        $this->assertSame(450, $starter->commissionBpsFor(20_000));
        $this->assertSame(1500, TaxRule::inForce('vat')?->rate_bps);
    }

    public function test_demo_seeder_creates_an_organizer_with_ten_events_and_a_seated_venue(): void
    {
        $this->seed([ReferenceDataSeeder::class, BillingSeeder::class, DemoSeeder::class]);

        $this->assertSame(10, Event::count());
        $this->assertSame(9, Event::published()->upcoming()->count());
        $this->assertSame(148, Seat::count());
        $this->assertSame(148, Event::whereNotNull('seat_map_id')->firstOrFail()->seatMap->seat_count);
    }
}
