<?php

namespace App\Filament\Resources\GatewayFeeRules\Pages;

use App\Filament\Resources\GatewayFeeRules\GatewayFeeRuleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageGatewayFeeRules extends ManageRecords
{
    protected static string $resource = GatewayFeeRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
