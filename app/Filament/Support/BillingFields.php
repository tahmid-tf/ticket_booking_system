<?php

namespace App\Filament\Support;

use App\Support\Money;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;

/**
 * Form fields and columns for money (stored in paisa, edited in taka) and
 * rates (stored in basis points, edited as percent).
 */
final class BillingFields
{
    /**
     * Show taka in the form and save integer paisa. Preserve blank values as null so an
     * optional amount can be distinguished from zero.
     */
    public static function money(string $name): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->minValue(0)
            ->step(0.01)
            ->prefix('৳')
            ->formatStateUsing(fn (?int $state) => $state === null ? null : number_format($state / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn (mixed $state) => $state === null || $state === '' ? null : Money::fromTaka(number_format((float) $state, 2, '.', '')));
    }

    /**
     * Edit a rate as a percentage and save whole basis points. Keep an empty field unset so
     * it can inherit a default.
     */
    public static function percent(string $name): TextInput
    {
        return TextInput::make($name)
            ->numeric()
            ->minValue(0)
            ->maxValue(100)
            ->step(0.01)
            ->suffix('%')
            ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
            ->dehydrateStateUsing(fn (mixed $state) => $state === null || $state === '' ? null : (int) round((float) $state * 100));
    }

    public static function moneyColumn(string $name): TextColumn
    {
        return TextColumn::make($name)
            ->formatStateUsing(fn (?int $state) => $state === null ? '—' : Money::format($state))
            ->alignEnd()
            ->sortable();
    }

    public static function percentColumn(string $name): TextColumn
    {
        return TextColumn::make($name)
            ->formatStateUsing(fn (?int $state) => $state === null ? '—' : rtrim(rtrim(number_format($state / 100, 2), '0'), '.').'%')
            ->alignEnd()
            ->sortable();
    }
}
