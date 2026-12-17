<?php

namespace App\Filament\Resources\Venues;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Venues\Pages\ManageVenues;
use App\Models\Venue;
use App\Support\Events\GoogleMapsLink;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Venues: shared ones (no organizer) and those organizers created in the event wizard.
 */
class VenueResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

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
            TextInput::make('map_url')
                ->label(__('Google Maps link'))
                ->placeholder('https://maps.app.goo.gl/…')
                ->helperText(__('In Google Maps, open the place, tap Share and paste the link here. The location is filled in for you.'))
                ->maxLength(2048)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (?string $state, Set $set) => self::locate($state, $set))
                ->rules([fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if (filled($value) && blank($get('latitude'))) {
                        $fail(__('We could not find a place in this link. Open the place in Google Maps, tap Share and copy the link again.'));
                    }
                }])
                ->columnSpanFull(),
            Hidden::make('latitude'),
            Hidden::make('longitude'),
            Hidden::make('map_place'),
            TextEntry::make('location')
                ->label(__('Location'))
                ->state(fn (Get $get) => filled($get('latitude'))
                    ? trim(($get('map_place') ? $get('map_place').' · ' : '').round((float) $get('latitude'), 6).', '.round((float) $get('longitude'), 6))
                    : __('No map location yet. Paste a Google Maps link above.'))
                ->url(fn (Get $get) => filled($get('latitude')) ? 'https://www.google.com/maps?q='.$get('latitude').','.$get('longitude') : null, shouldOpenInNewTab: true)
                ->color(fn (Get $get) => filled($get('latitude')) ? 'primary' : 'gray')
                ->icon(Heroicon::OutlinedMapPin),
            View::make('filament.venue-map')
                ->key('map_preview')
                ->viewData(fn (Get $get) => ['latitude' => $get('latitude'), 'longitude' => $get('longitude'), 'place' => $get('map_place')])
                ->visible(fn (Get $get) => filled($get('latitude')) && filled($get('longitude')))
                ->columnSpanFull(),
            TextInput::make('capacity')->numeric()->minValue(1),
        ]);
    }

    /**
     * Fills the location from a pasted Google Maps link, the same way the
     * organizer's event wizard does. A link that cannot be read clears it,
     * and saving then asks for a better link.
     */
    private static function locate(?string $pasted, Set $set): void
    {
        $set('latitude', null);
        $set('longitude', null);
        $set('map_place', null);

        if (blank($pasted)) {
            return;
        }

        $url = GoogleMapsLink::extract($pasted);
        $location = $url === null ? null : app(GoogleMapsLink::class)->locate($url);

        if ($location === null) {
            Notification::make()->title(__('We could not find a place in this link. Open the place in Google Maps, tap Share and copy the link again.'))->danger()->send();

            return;
        }

        if (! GoogleMapsLink::isInBangladesh($location['latitude'], $location['longitude'])) {
            Notification::make()->title(__('Choose a place inside Bangladesh.'))->danger()->send();

            return;
        }

        $set('map_url', $url);
        $set('latitude', $location['latitude']);
        $set('longitude', $location['longitude']);
        $set('map_place', $location['map_place']);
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
                IconColumn::make('on_map')
                    ->label(__('On map'))
                    ->state(fn (Venue $record) => $record->latitude !== null && $record->longitude !== null)
                    ->boolean()
                    ->url(fn (Venue $record) => $record->latitude !== null ? 'https://www.google.com/maps?q='.$record->latitude.','.$record->longitude : null, shouldOpenInNewTab: true),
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
