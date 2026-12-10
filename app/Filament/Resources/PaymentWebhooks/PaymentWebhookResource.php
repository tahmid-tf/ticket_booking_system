<?php

namespace App\Filament\Resources\PaymentWebhooks;

use App\Enums\PaymentGateway;
use App\Filament\Resources\PaymentWebhooks\Pages\ManagePaymentWebhooks;
use App\Models\PaymentWebhook;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Webhooks received from payment gateways, deduplicated by event ID.
 */
class PaymentWebhookResource extends Resource
{
    protected static ?string $model = PaymentWebhook::class;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    public static function getNavigationGroup(): ?string
    {
        return __('Sales');
    }

    public static function getModelLabel(): string
    {
        return __('payment webhook');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('gateway')->badge(),
                TextColumn::make('type')->searchable(),
                TextColumn::make('event_id')->label(__('Event ID'))->fontFamily('mono')->searchable()->limit(30),
                IconColumn::make('processed_at')->label(__('Processed'))->boolean()->state(fn (PaymentWebhook $record) => $record->processed_at !== null),
                TextColumn::make('error')->wrap()->limit(60)->color('danger')->placeholder('—'),
                TextColumn::make('created_at')->label(__('Received'))->dateTime(timezone: config('brand.display_timezone'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('gateway')->options(PaymentGateway::class),
                TernaryFilter::make('processed_at')->label(__('Processed'))->nullable(),
                TernaryFilter::make('error')->label(__('Has error'))->nullable(),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextEntry::make('gateway')->badge(),
            TextEntry::make('type'),
            TextEntry::make('processed_at')->dateTime(timezone: config('brand.display_timezone'))->placeholder(__('Not processed')),
            TextEntry::make('error')->placeholder('—')->columnSpanFull(),
            ViewEntry::make('payload')->view('filament.json-payload')->columnSpanFull(),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManagePaymentWebhooks::route('/')];
    }
}
