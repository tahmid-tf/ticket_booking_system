<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\Organization;
use App\Support\Admin\PlatformMetrics;
use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Rank organizers by gross ticket sales over the last 30 days.
 */
class TopOrganizers extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Top organizers, last 30 days'))
            ->query(fn () => app(PlatformMetrics::class)->topOrganizers(now()->subDays(30)->toImmutable()))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label(__('Organizer'))->url(fn (Organization $record) => OrganizationResource::getUrl('view', ['record' => $record])),
                TextColumn::make('kyc_status')->label(__('Verification'))->badge(),
                TextColumn::make('orders_count')->label(__('Orders'))->numeric()->alignEnd(),
                TextColumn::make('gmv')->label(__('Ticket sales'))->formatStateUsing(fn ($state) => Money::format((int) $state))->alignEnd(),
            ]);
    }
}
