<?php

namespace App\Filament\Resources\PaymentWebhooks\Pages;

use App\Filament\Resources\PaymentWebhooks\PaymentWebhookResource;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentWebhooks extends ManageRecords
{
    protected static string $resource = PaymentWebhookResource::class;
}
