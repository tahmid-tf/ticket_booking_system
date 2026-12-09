<?php

namespace App\Filament\Resources\SubscriptionInvoices;

use App\Filament\Concerns\RestrictedToBillingAdmins;
use App\Filament\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Resources\SubscriptionInvoices\Pages\ViewSubscriptionInvoice;
use App\Filament\Resources\SubscriptionInvoices\Schemas\SubscriptionInvoiceInfolist;
use App\Filament\Resources\SubscriptionInvoices\Tables\SubscriptionInvoicesTable;
use App\Models\SubscriptionInvoice;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Organizer subscription invoices, read only. Invoices change only through payments.
 */
class SubscriptionInvoiceResource extends Resource
{
    use RestrictedToBillingAdmins;

    protected static ?string $model = SubscriptionInvoice::class;

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'number';

    public static function infolist(Schema $schema): Schema
    {
        return SubscriptionInvoiceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SubscriptionInvoicesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptionInvoices::route('/'),
            'view' => ViewSubscriptionInvoice::route('/{record}'),
        ];
    }
}
