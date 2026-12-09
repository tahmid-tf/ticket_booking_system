<?php

namespace App\Filament\Resources\SubscriptionInvoices\Schemas;

use App\Enums\InvoiceStatus;

final class SubscriptionInvoicesStatusColor
{
    public static function for(InvoiceStatus $status): string
    {
        return match ($status) {
            InvoiceStatus::Paid => 'success',
            InvoiceStatus::Open => 'warning',
            InvoiceStatus::Draft, InvoiceStatus::Void => 'gray',
        };
    }
}
