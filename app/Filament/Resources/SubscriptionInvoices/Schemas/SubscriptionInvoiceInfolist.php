<?php

namespace App\Filament\Resources\SubscriptionInvoices\Schemas;

use App\Enums\InvoiceStatus;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SubscriptionInvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $money = fn (?int $state) => $state === null ? '—' : Money::format($state, decimals: true);

        return $schema
            ->components([
                Section::make(__('Invoice'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('number'),
                        TextEntry::make('organization.name')->label(__('Organization')),
                        TextEntry::make('status')->badge()->color(fn (InvoiceStatus $state) => SubscriptionInvoicesStatusColor::for($state)),
                        TextEntry::make('description')->columnSpan(2),
                        TextEntry::make('plan.name')->label(__('Plan')),
                        TextEntry::make('period_start')->dateTime(),
                        TextEntry::make('period_end')->dateTime(),
                        TextEntry::make('due_at')->dateTime()->placeholder('—'),
                    ]),
                Section::make(__('Amounts'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('credit')->formatStateUsing($money),
                        TextEntry::make('subtotal')->formatStateUsing($money),
                        TextEntry::make('vat')->formatStateUsing($money),
                        TextEntry::make('total')->formatStateUsing($money)->weight('bold'),
                    ]),
                Section::make(__('Payment'))
                    ->columns(4)
                    ->schema([
                        TextEntry::make('gateway')->badge()->placeholder('—'),
                        TextEntry::make('gateway_txn_id')->label(__('Transaction ID'))->copyable()->placeholder('—'),
                        TextEntry::make('gateway_reference')->label(__('Checkout reference'))->placeholder('—'),
                        TextEntry::make('paid_at')->dateTime()->placeholder('—'),
                    ]),
            ]);
    }
}
