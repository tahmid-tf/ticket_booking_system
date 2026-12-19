<?php

namespace App\Filament\Resources\Payouts\Pages;

use App\Enums\EventPayoutState;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Support\Payouts\EventPayouts;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPayouts extends ListRecords
{
    protected static string $resource = PayoutResource::class;

    public function getTabs(): array
    {
        return [
            'requested' => $this->stateTab(__('Requests'), EventPayoutState::Requested, 'warning'),
            'not_requested' => $this->stateTab(__('Ended, not requested'), EventPayoutState::NotRequested, 'info'),
            'rejected' => $this->stateTab(__('Rejected'), EventPayoutState::Rejected, 'danger'),
            'paid' => $this->stateTab(__('Paid'), EventPayoutState::Paid),
            'all' => Tab::make(__('All')),
        ];
    }

    /**
     * Requests first; when there are none, the events nobody asked for yet.
     */
    public function getDefaultActiveTab(): string|int|null
    {
        return EventPayouts::events(EventPayoutState::Requested)->doesntExist() && EventPayouts::events(EventPayoutState::NotRequested)->exists()
            ? 'not_requested'
            : 'requested';
    }

    /**
     * @param  string|null  $countColor  shows how many are waiting
     */
    private function stateTab(string $label, EventPayoutState $state, ?string $countColor = null): Tab
    {
        $tab = Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('events.id', EventPayouts::events($state)->select('events.id')));

        return $countColor === null ? $tab : $tab
            ->badge(fn () => EventPayouts::events($state)->count() ?: null)
            ->badgeColor($countColor);
    }
}
