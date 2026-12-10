<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Filament\Support\BillingFields;
use App\Models\Payment;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Payment attempts with the gateway's raw response, for chasing failed or disputed payments.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function getNavigationGroup(): ?string
    {
        return __('Sales');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('order:id,ulid,reference'))
            ->columns([
                TextColumn::make('order.reference')->label(__('Order'))->fontFamily('mono')->searchable()
                    ->url(fn (Payment $record) => $record->order ? OrderResource::getUrl('view', ['record' => $record->order]) : null),
                TextColumn::make('gateway')->badge(),
                TextColumn::make('method')->placeholder('—'),
                TextColumn::make('gateway_txn_id')->label(__('Transaction'))->fontFamily('mono')->searchable()->placeholder('—'),
                BillingFields::moneyColumn('amount'),
                TextColumn::make('status')->badge(),
                TextColumn::make('failure_reason')->wrap()->limit(50)->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Created'))->dateTime(timezone: config('brand.display_timezone'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('gateway')->options(PaymentGateway::class),
                SelectFilter::make('status')->options(PaymentStatus::class),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextEntry::make('gateway')->badge(),
            TextEntry::make('status')->badge(),
            TextEntry::make('gateway_txn_id')->label(__('Transaction'))->placeholder('—'),
            TextEntry::make('gateway_payment_id')->label(__('Gateway payment ID'))->placeholder('—'),
            TextEntry::make('failure_reason')->placeholder('—')->columnSpan(2),
            ViewEntry::make('payload')->label(__('Gateway response'))->view('filament.json-payload')->columnSpanFull(),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManagePayments::route('/')];
    }
}
