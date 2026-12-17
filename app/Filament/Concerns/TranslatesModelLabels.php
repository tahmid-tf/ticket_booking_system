<?php

namespace App\Filament\Concerns;

use Illuminate\Support\Str;

use function Filament\Support\get_model_label;

/**
 * Model names Filament builds by itself ("venue", "venues") go through the
 * translations too, so menus, titles and buttons read in the chosen language.
 * The English singular and plural are the translation keys.
 */
trait TranslatesModelLabels
{
    public static function getModelLabel(): string
    {
        return __(static::englishModelLabel());
    }

    public static function getPluralModelLabel(): string
    {
        return __(static::$pluralModelLabel ?? Str::plural(static::englishModelLabel()));
    }

    private static function englishModelLabel(): string
    {
        return static::$modelLabel ?? get_model_label(static::getModel());
    }
}
