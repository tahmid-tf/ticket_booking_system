<?php

namespace App\Filament\Resources\Organizations\Pages;

use App\Filament\Resources\Organizations\OrganizationResource;
use Filament\Resources\Pages\ListRecords;

class ListOrganizations extends ListRecords
{
    protected static string $resource = OrganizationResource::class;

    public function getSubheading(): ?string
    {
        return __('Pick an organization, then open its organizer panel to run it with full owner access.');
    }
}
