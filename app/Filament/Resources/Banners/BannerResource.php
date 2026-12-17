<?php

namespace App\Filament\Resources\Banners;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Banners\Pages\ManageBanners;
use App\Models\Banner;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Home page announcements. The first showing banner by sort order is displayed.
 */
class BannerResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

    protected static ?string $model = Banner::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    public static function getNavigationGroup(): ?string
    {
        return __('Site content');
    }

    public static function form(Schema $schema): Schema
    {
        $timezone = config('brand.display_timezone');

        return $schema->columns(2)->components([
            TextInput::make('title')->required()->maxLength(160),
            TextInput::make('title_bn')->label(__('Title (Bangla)'))->maxLength(160),
            TextInput::make('link_url')->label(__('Link'))->maxLength(500)->regex('#^(https://\S+|/(?!/)\S*)$#')->helperText(__('Optional. Use a full https:// address or a path on this site.')),
            TextInput::make('sort_order')->numeric()->minValue(0)->default(0)->required(),
            DateTimePicker::make('starts_at')->label(__('Show from'))->timezone($timezone)->native(false),
            DateTimePicker::make('ends_at')->label(__('Show until'))->timezone($timezone)->native(false)->after('starts_at'),
            Toggle::make('is_active')->label(__('Active'))->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $timezone = config('brand.display_timezone');

        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('title')->wrap()->searchable(),
                TextColumn::make('starts_at')->label(__('From'))->dateTime(timezone: $timezone)->placeholder(__('Now')),
                TextColumn::make('ends_at')->label(__('Until'))->dateTime(timezone: $timezone)->placeholder(__('No end')),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
                TextColumn::make('sort_order')->numeric(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBanners::route('/')];
    }
}
