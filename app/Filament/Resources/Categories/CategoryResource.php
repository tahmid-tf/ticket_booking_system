<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Category;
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
 * Manage the categories buyers use to browse events, including translated labels and
 * display order.
 */
class CategoryResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

    protected static ?string $model = Category::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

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
            TextInput::make('hue')->label(__('Colour hue (0–359)'))->numeric()->minValue(0)->maxValue(359)->default(345)->required(),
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
                TextColumn::make('slug')->color('gray'),
                TextColumn::make('events_count')->label(__('Events'))->counts('events')->numeric(),
                IconColumn::make('is_active')->label(__('Shown'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
