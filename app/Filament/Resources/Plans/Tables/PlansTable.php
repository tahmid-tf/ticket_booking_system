<?php

namespace App\Filament\Resources\Plans\Tables;

use App\Filament\Support\BillingFields;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->searchable()->description(fn ($record) => $record->slug),
                BillingFields::moneyColumn('monthly_price')->label(__('Monthly')),
                BillingFields::moneyColumn('per_event_price')->label(__('Per event')),
                BillingFields::percentColumn('commission_bps')->label(__('Commission')),
                BillingFields::moneyColumn('per_ticket_fixed')->label(__('Fixed fee')),
                BillingFields::moneyColumn('per_ticket_cap')->label(__('Cap')),
                TextColumn::make('subscriptions_count')->counts(['subscriptions' => fn ($query) => $query->where('status', 'active')])->label(__('Active subscribers'))->alignEnd(),
                IconColumn::make('is_public')->boolean()->label(__('Public')),
                IconColumn::make('is_active')->boolean()->label(__('Active')),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
