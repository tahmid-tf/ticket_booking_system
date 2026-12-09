<?php

namespace App\Filament\Resources\Addons;

use App\Enums\AddonPricing;
use App\Filament\Concerns\RestrictedToBillingAdmins;
use App\Filament\Resources\Addons\Pages\ManageAddons;
use App\Filament\Support\BillingFields;
use App\Models\Addon;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Paid extras organizers add to events. Deactivate instead of deleting.
 */
class AddonResource extends Resource
{
    use RestrictedToBillingAdmins;

    protected static ?string $model = Addon::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPuzzlePiece;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->required()->maxLength(80),
                TextInput::make('slug')->required()->alphaDash()->unique(ignoreRecord: true)->disabledOn('edit'),
                Textarea::make('description')->columnSpanFull()->maxLength(255),
                Select::make('pricing')->options(AddonPricing::class)->required()->live(),
                BillingFields::money('price')->required(),
                TextInput::make('unit_label')->helperText(__('For per-unit pricing, e.g. "message" or "device".'))->maxLength(30),
                TextInput::make('sort_order')->numeric()->default(0)->required(),
                Toggle::make('is_active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (Addon $record) => $record->slug),
                TextColumn::make('pricing')->badge(),
                BillingFields::moneyColumn('price'),
                TextColumn::make('unit_label'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAddons::route('/'),
        ];
    }
}
