<?php

namespace App\Filament\Support;

use Closure;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;

/**
 * The last step of every action that moves money: what is about to happen, in
 * full, before the button that does it.
 */
final class ConfirmStep
{
    /**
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
