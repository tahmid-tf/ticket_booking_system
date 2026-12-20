<?php

namespace App\Filament\Widgets;

use App\Models\PlatformSetting;
use App\Support\Admin\PlatformMetrics;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Compare the last 30 days of platform activity with the preceding 30 days.
 */
class PlatformStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getHeading(): ?string
    {
        return __('Last 30 days');
    }

    protected function getStats(): array
    {
        $metrics = app(PlatformMetrics::class);
        $now = CarbonImmutable::now();
        $from = $now->subDays(30);
        $previous = $from->subDays(30);

        $gmv = $metrics->gmv($from, $now);
        $revenue = $metrics->revenue($from, $now);
        $vat = $metrics->vat($from, $now);
        $payouts = $metrics->payoutsAwaiting();

        return [
            Stat::make(__('Ticket sales (GMV)'), Money::format($gmv))
                ->description($this->change($gmv, $metrics->gmv($previous, $from)))
                ->chart(array_column($metrics->dailyGmv(), 'total')),
            Stat::make(__('Platform revenue'), Money::format($revenue))
                ->description($this->change($revenue, $metrics->revenue($previous, $from))),
            ...($vat > 0 || PlatformSetting::vatEnabled() ? [Stat::make(__('VAT on fees'), Money::format($vat))] : []),
            Stat::make(__('Active events'), number_format($metrics->activeEvents())),
            Stat::make(__('Organizers to verify'), number_format($metrics->kycQueue())),
            ...(config('features.organizer_payouts') ? [
                Stat::make(__('Payout requests'), Money::format($payouts['amount']))
                    ->description(trans_choice('{0} None waiting|{1} :count to review|[2,*] :count to review', $payouts['count'], ['count' => $payouts['count']])),
            ] : []),
        ];
    }

    /**
     * Show a message when the previous period had no sales because a percentage change from
     * zero is undefined.
     */
    private function change(int $current, int $previous): string
    {
        if ($previous === 0) {
            return __('No sales in the 30 days before');
        }

        $percent = (int) round(($current - $previous) / $previous * 100);

        return __(':percent% vs the 30 days before', ['percent' => ($percent > 0 ? '+' : '').$percent]);
    }
}
