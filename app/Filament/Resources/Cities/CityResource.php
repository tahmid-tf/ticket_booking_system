<?php

namespace App\Filament\Resources\Cities;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Cities\Pages\ManageCities;
use App\Models\City;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Manage the cities available in event search and the coordinates used for location-based
 * browsing.
 */
class CityResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

    protected static ?string $model = City::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    public static function getNavigationGroup(): ?string
    {
        return __('Site content');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(80),
            TextInput::make('name_bn')->label(__('Name (Bangla)'))->maxLength(80),
            TextInput::make('slug')->required()->alphaDash()->maxLength(80)->unique(ignoreRecord: true),
            TextInput::make('division')->maxLength(40),
            TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180),
            TextInput::make('sort_order')->numeric()->minValue(0)->default(0)->required(),
            Toggle::make('is_active')->label(__('Shown on the site'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('name_bn')->label(__('Bangla'))->placeholder('—'),
                TextColumn::make('division')->placeholder('—'),
                TextColumn::make('venues_count')->label(__('Venues'))->counts('venues')->numeric(),
                IconColumn::make('is_active')->label(__('Shown'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCities::route('/')];
    }
}
