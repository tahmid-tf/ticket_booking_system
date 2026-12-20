<?php

namespace App\Filament\Widgets;

use App\Support\Admin\PlatformMetrics;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

/**
 * Chart gross ticket sales by local day. PlatformMetrics returns amounts in paisa and the
 * chart displays taka.
 */
class GmvChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    public function getHeading(): string
    {
        return __('Ticket sales per day (৳)');
    }

    protected function getData(): array
    {
        $days = app(PlatformMetrics::class)->dailyGmv();

        return [
            'datasets' => [[
                'label' => __('Ticket sales'),
                'data' => array_map(fn (array $day) => round($day['total'] / 100, 2), $days),
            ]],
            'labels' => array_map(fn (array $day) => CarbonImmutable::parse($day['date'])->format('j M'), $days),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
