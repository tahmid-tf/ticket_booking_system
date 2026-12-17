<?php

namespace App\Filament\Resources\Venues;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Resources\Venues\Pages\ManageVenues;
use App\Models\Venue;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Venues: shared ones (no organizer) and those organizers created in the event wizard.
 */
class VenueResource extends Resource
{
    use RestrictedToSupportAdmins;

    protected static ?string $model = Venue::class;

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    public static function getNavigationGroup(): ?string
    {
        return __('Site content');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->required()->maxLength(150),
            TextInput::make('slug')->required()->alphaDash()->maxLength(180)->unique(ignoreRecord: true),
            Select::make('city_id')->label(__('City'))->relationship('city', 'name')->searchable()->preload()->required(),
            Select::make('organization_id')->label(__('Organizer'))->relationship('organization', 'name')->searchable()->placeholder(__('Shared venue')),
            Textarea::make('address')->required()->maxLength(500)->columnSpanFull(),
            TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180),
            TextInput::make('capacity')->numeric()->minValue(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with(['city:id,name', 'organization:id,name']))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('city.name')->label(__('City')),
                TextColumn::make('organization.name')->label(__('Organizer'))->placeholder(__('Shared')),
                TextColumn::make('capacity')->numeric()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('city_id')->label(__('City'))->relationship('city', 'name'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageVenues::route('/')];
    }
}
