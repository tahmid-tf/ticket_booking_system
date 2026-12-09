<?php

namespace App\Filament\Resources\GatewayFeeRules;

use App\Enums\PaymentGateway;
use App\Filament\Concerns\RestrictedToBillingAdmins;
use App\Filament\Resources\GatewayFeeRules\Pages\ManageGatewayFeeRules;
use App\Filament\Support\BillingFields;
use App\Models\GatewayFeeRule;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * What each payment method costs us, used by the fee calculator.
 */
class GatewayFeeRuleResource extends Resource
{
    use RestrictedToBillingAdmins;

    protected static ?string $model = GatewayFeeRule::class;

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function getModelLabel(): string
    {
        return __('gateway fee');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('gateway')->options(PaymentGateway::class)->required(),
                TextInput::make('method')->required()->alphaDash()->maxLength(40)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get) => $rule->where('gateway', $get('gateway')))
                    ->helperText(__('e.g. bkash, mobile_banking, card_local, card_international')),
                BillingFields::percent('percent_bps')->label(__('Percentage'))->required(),
                BillingFields::money('fixed')->label(__('Fixed fee per payment'))->default(0)->required(),
                Toggle::make('is_active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('gateway')->badge()->sortable(),
                TextColumn::make('method')->searchable(),
                BillingFields::percentColumn('percent_bps')->label(__('Percentage')),
                BillingFields::moneyColumn('fixed')->label(__('Fixed')),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGatewayFeeRules::route('/'),
        ];
    }
}
