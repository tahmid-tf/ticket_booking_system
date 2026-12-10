<?php

namespace Tests\Feature\Admin;

use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Organization;
use App\Support\Admin\PlatformMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_revenue_and_vat_count_only_sold_orders_in_the_window(): void
    {
        $this->travelTo('2026-12-10 06:00:00');
        $organization = Organization::factory()->create();
        $event = Event::factory()->for($organization)->create();
        $order = fn (array $attributes) => Order::factory()->for($event)->create(['organization_id' => $organization->id, 'platform_fee' => 6_000, 'vat' => 900, ...$attributes]);

        $order(['status' => OrderStatus::Paid, 'total' => 100_000, 'paid_at' => now()->subDays(2)]);
        $order(['status' => OrderStatus::PartiallyRefunded, 'total' => 50_000, 'paid_at' => now()->subDay()]);
        $order(['status' => OrderStatus::Refunded, 'total' => 70_000, 'paid_at' => now()->subDay()]);
        $order(['status' => OrderStatus::Paid, 'total' => 90_000, 'paid_at' => now()->subDays(40)]);
        LedgerEntry::record($organization, LedgerEntryType::Addon, -2_500);
        $this->travel(1)->hour();

        $metrics = app(PlatformMetrics::class);
        $from = CarbonImmutable::now()->subDays(30);

        $this->assertSame(150_000, $metrics->gmv($from, CarbonImmutable::now()));
        $this->assertSame(14_500, $metrics->revenue($from, CarbonImmutable::now()));
        $this->assertSame(1_800, $metrics->vat($from, CarbonImmutable::now()));
        $this->assertSame([$organization->id], $metrics->topOrganizers($from)->pluck('id')->all());
    }

    public function test_daily_sales_fill_empty_days_and_use_dhaka_dates(): void
    {
        $this->travelTo('2026-12-10 06:00:00');
        $event = Event::factory()->create();
        Order::factory()->for($event)->create(['organization_id' => $event->organization_id, 'status' => OrderStatus::Paid, 'total' => 40_000, 'paid_at' => '2026-12-09 19:00:00']);

        $days = app(PlatformMetrics::class)->dailyGmv(3);

        $this->assertSame([
            ['date' => '2026-12-08', 'total' => 0],
            ['date' => '2026-12-09', 'total' => 0],
            ['date' => '2026-12-10', 'total' => 40_000],
        ], $days);
    }
}
