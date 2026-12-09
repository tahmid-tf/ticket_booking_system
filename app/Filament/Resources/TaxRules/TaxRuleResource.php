<?php

namespace App\Filament\Resources\TaxRules;

use App\Filament\Concerns\RestrictedToBillingAdmins;
use App\Filament\Resources\TaxRules\Pages\ManageTaxRules;
use App\Filament\Support\BillingFields;
use App\Models\TaxRule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Tax rates by date. To change a rate, end the current rule and add a new one
 * so past invoices keep the rate that applied when they were issued.
 */
class TaxRuleResource extends Resource
{
    use RestrictedToBillingAdmins;

    protected static ?string $model = TaxRule::class;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('code')->required()->alphaDash()->default('vat')->maxLength(20),
                TextInput::make('name')->required()->maxLength(80),
                BillingFields::percent('rate_bps')->label(__('Rate'))->required(),
                DatePicker::make('effective_from')->required()->native(false),
                DatePicker::make('effective_to')->native(false)->afterOrEqual('effective_from')->placeholder(__('Open-ended')),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_from', 'desc')
            ->columns([
                TextColumn::make('code')->badge(),
                TextColumn::make('name'),
                BillingFields::percentColumn('rate_bps')->label(__('Rate')),
                TextColumn::make('effective_from')->date()->sortable(),
                TextColumn::make('effective_to')->date()->placeholder(__('Open-ended')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTaxRules::route('/'),
        ];
    }
}
