<?php

namespace App\Filament\Resources\SubscriptionInvoices\Tables;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentGateway;
use App\Filament\Resources\SubscriptionInvoices\Schemas\SubscriptionInvoicesStatusColor;
use App\Filament\Support\BillingFields;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SubscriptionInvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['organization', 'plan']))
            ->columns([
                TextColumn::make('number')->searchable(),
                TextColumn::make('organization.name')->label(__('Organization'))->searchable(),
                TextColumn::make('plan.name')->label(__('Plan')),
                BillingFields::moneyColumn('total'),
                TextColumn::make('status')->badge()->color(fn (InvoiceStatus $state) => SubscriptionInvoicesStatusColor::for($state)),
                TextColumn::make('gateway')->badge()->placeholder('—'),
                TextColumn::make('created_at')->label(__('Issued'))->dateTime()->sortable(),
                TextColumn::make('paid_at')->dateTime()->sortable()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(InvoiceStatus::cases())->mapWithKeys(fn (InvoiceStatus $status) => [$status->value => ucfirst($status->value)])),
                SelectFilter::make('gateway')->options(PaymentGateway::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
