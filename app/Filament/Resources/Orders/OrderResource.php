<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentGateway;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\BillingFields;
use App\Models\Order;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every order on the platform. Staff look orders up for buyers and organizers;
 * finance can refund from the order page.
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationGroup(): ?string
    {
        return __('Sales');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['event:id,title', 'organization:id,name']))
            ->columns([
                TextColumn::make('reference')->fontFamily('mono')->searchable()->copyable(),
                TextColumn::make('buyer_name')->label(__('Buyer'))->description(fn (Order $record) => $record->buyer_phone ?? $record->buyer_email)->searchable(['buyer_name', 'buyer_phone', 'buyer_email']),
                TextColumn::make('event.title')->label(__('Event'))->wrap()->limit(40),
                TextColumn::make('organization.name')->label(__('Organizer'))->toggleable(),
                BillingFields::moneyColumn('total'),
                TextColumn::make('gateway')->badge()->placeholder('—'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('paid_at')->label(__('Paid'))->dateTime(timezone: config('brand.display_timezone'))->sortable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class),
                SelectFilter::make('gateway')->options(PaymentGateway::class),
                Filter::make('paid_between')
                    ->schema([DatePicker::make('from')->label(__('Paid from')), DatePicker::make('until')->label(__('Paid until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where('paid_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where('paid_at', '<', now()->parse($date)->addDay()))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn (?int $state) => $state === null ? '—' : Money::format($state);

        return $schema->components([
            Section::make(__('Order'))->columns(3)->schema([
                TextEntry::make('reference')->fontFamily('mono')->copyable(),
                TextEntry::make('status')->badge(),
                TextEntry::make('gateway')->badge()->placeholder('—'),
                TextEntry::make('event.title')->label(__('Event')),
                TextEntry::make('organization.name')->label(__('Organizer')),
                TextEntry::make('paid_at')->label(__('Paid'))->dateTime(timezone: config('brand.display_timezone'))->placeholder('—'),
                TextEntry::make('buyer_name')->label(__('Buyer'))->placeholder('—'),
                TextEntry::make('buyer_phone')->label(__('Phone'))->placeholder('—'),
                TextEntry::make('buyer_email')->label(__('Email'))->placeholder('—'),
            ]),
            Section::make(__('Amounts'))->columns(4)->schema([
                TextEntry::make('subtotal')->formatStateUsing($money),
                TextEntry::make('discount')->formatStateUsing($money),
                TextEntry::make('platform_fee')->label(__('Platform fee'))->formatStateUsing($money),
                TextEntry::make('gateway_fee')->label(__('Payment processing'))->formatStateUsing($money),
                TextEntry::make('vat')->label(__('VAT'))->formatStateUsing($money),
                TextEntry::make('total')->label(__('Buyer paid'))->formatStateUsing($money)->weight('bold'),
                TextEntry::make('organizer_net')->label(__('Organizer net'))->formatStateUsing($money),
            ]),
            Section::make(__('Tickets'))->schema([
                RepeatableEntry::make('tickets')->state(fn (Order $record) => $record->tickets()->with('ticketType')->get())->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('number')->label(__('Ticket number'))->fontFamily('mono'),
                    TextEntry::make('ticketType.name')->label(__('Ticket type')),
                    TextEntry::make('holder_name')->label(__('Holder'))->placeholder('—'),
                    TextEntry::make('status')->badge(),
                ]),
            ]),
            Section::make(__('Payments'))->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('gateway')->badge(),
                    TextEntry::make('gateway_txn_id')->label(__('Transaction'))->fontFamily('mono')->placeholder('—'),
                    TextEntry::make('amount')->formatStateUsing($money),
                    TextEntry::make('status')->badge(),
                ]),
            ]),
            Section::make(__('Refunds'))->visible(fn (Order $record) => $record->refunds()->exists())->schema([
                RepeatableEntry::make('refunds')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('amount')->formatStateUsing($money),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('reason'),
                    TextEntry::make('requester.name')->label(__('By'))->placeholder(__('System')),
                ]),
            ]),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
