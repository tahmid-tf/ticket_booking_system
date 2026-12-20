<?php

namespace App\Support\Admin;

use App\Enums\EventStatus;
use App\Enums\KycStatus;
use App\Enums\LedgerEntryType;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Models\Event;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Payout;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Platform-wide numbers for the admin dashboard. Money is in paisa.
 */
class PlatformMetrics
{
    public const SOLD_STATUSES = [OrderStatus::Paid, OrderStatus::PartiallyRefunded];

    /**
     * Gross ticket sales (what buyers paid) between two instants.
     */
    public function gmv(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $this->soldBetween($from, $to)->sum('total');
    }

    /**
     * Platform revenue: commission on sold orders (whoever paid it) plus add-ons
     * charged to organizers. Fully refunded orders drop out.
     */
    public function revenue(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $commission = (int) $this->soldBetween($from, $to)->sum('platform_fee');
        $addons = -(int) LedgerEntry::where('type', LedgerEntryType::Addon)->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('amount');

        return $commission + $addons;
    }

    /**
     * VAT on the platform's fees for sold orders.
     */
    public function vat(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $this->soldBetween($from, $to)->sum('vat');
    }

    public function activeEvents(): int
    {
        return Event::where('status', EventStatus::Published)->where('ends_at', '>', now())->count();
    }

    public function kycQueue(): int
    {
        return Organization::where('kyc_status', KycStatus::Pending)->whereNotNull('kyc_submitted_at')->count();
    }

    /**
     * @return array{count: int, amount: int}
     */
    public function payoutsAwaiting(): array
    {
        $query = Payout::whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing]);

        return ['count' => (clone $query)->count(), 'amount' => (int) $query->sum('amount')];
    }

    /**
     * GMV per Dhaka day for the last $days days, oldest first, including empty days.
     *
     * @return list<array{date: string, total: int}>
     */
    public function dailyGmv(int $days = 30): array
    {
        $timezone = config('brand.display_timezone');
        $from = CarbonImmutable::now($timezone)->startOfDay()->subDays($days - 1);

        // Asia/Dhaka has no daylight saving, so a fixed offset gives the local day.
        $totals = Order::whereIn('status', self::SOLD_STATUSES)
            ->where('paid_at', '>=', $from->utc())
            ->groupBy('day')
            ->selectRaw('date(date_add(paid_at, interval ? minute)) as day, sum(total) as total', [$from->utcOffset()])
            ->pluck('total', 'day');

        return collect(range(0, $days - 1))
            ->map(fn (int $offset) => $from->addDays($offset)->toDateString())
            ->map(fn (string $date) => ['date' => $date, 'total' => (int) ($totals[$date] ?? 0)])
            ->all();
    }

    /**
     * Organizations ranked by GMV since $from, with `gmv` and `orders_count` columns.
     *
     * @return Builder<Organization>
     */
    public function topOrganizers(CarbonImmutable $from, int $limit = 10): Builder
    {
        return Organization::query()
            ->joinSub(
                Order::whereIn('status', self::SOLD_STATUSES)->where('paid_at', '>=', $from)
                    ->groupBy('organization_id')
                    ->selectRaw('organization_id, sum(total) as gmv, count(*) as orders_count'),
                'sales',
                'sales.organization_id',
                '=',
                'organizations.id',
            )
            ->select('organizations.*', 'sales.gmv', 'sales.orders_count')
            ->orderByDesc('sales.gmv')
            ->limit($limit);
    }

    /**
     * Include the start of the reporting period and exclude its end so adjacent periods
     * never count the same payment twice.
     *
     * @return Builder<Order>
     */
    private function soldBetween(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Order::whereIn('status', self::SOLD_STATUSES)->where('paid_at', '>=', $from)->where('paid_at', '<', $to);
    }
}
