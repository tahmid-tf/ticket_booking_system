<?php

namespace App\Filament\Resources\Plans\Pages;

use App\Filament\Resources\Plans\PlanResource;
use Filament\Resources\Pages\EditRecord;

/**
 * Plans are never deleted (subscriptions and orders point at them); switch "Can be chosen" off instead.
 */
class EditPlan extends EditRecord
{
    protected static string $resource = PlanResource::class;
}
