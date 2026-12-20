<?php

namespace App\Filament\Support;

use Closure;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Show the full details of a financial action before the admin confirms it.
 */
final class ConfirmStep
{
    /**
     * Evaluate the summary when the confirmation step renders so it reflects the values
     * entered in the preceding steps.
     *
     * @param  Closure(mixed...): array<string, string|null>  $summary  label => value, worked out from what was typed; empty values are left out
     */
    public static function make(Closure $summary, string|Closure $warning): Step
    {
        return Step::make('confirm')
            ->label(__('Confirm'))
            ->schema([
                View::make('filament.confirm-summary')->viewData(fn (View $component) => [
                    'summary' => array_filter($component->evaluate($summary), filled(...)),
                    'warning' => $component->evaluate($warning),
                ]),
            ]);
    }
}
