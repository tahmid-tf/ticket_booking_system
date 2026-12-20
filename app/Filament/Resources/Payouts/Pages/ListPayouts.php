<?php

namespace App\Filament\Resources\Payouts\Pages;

use App\Enums\EventPayoutState;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Support\Payouts\EventPayouts;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class ListPayouts extends ListRecords
{
    protected static string $resource = PayoutResource::class;

    /**
     * Group rejected cancellations with rejected payouts. The cancellation tab keeps
     * completed cases visible but counts only requests awaiting review.
     */
    public function getTabs(): array
    {
        return [
            'requested' => $this->stateTab(__('Requests'), EventPayoutState::Requested, 'warning'),
            'not_requested' => $this->stateTab(__('Ended, not requested'), EventPayoutState::NotRequested, 'info'),
            'rejected' => $this->stateTab(__('Rejected'), [EventPayoutState::Rejected, EventPayoutState::CancellationRejected], 'danger'),
            // The count is what waits for an answer; events already cancelled stay listed below.
            'cancelled' => $this->stateTab(__('Cancelled'), [EventPayoutState::CancellationRequested, EventPayoutState::Cancelled])
                ->badge(fn () => EventPayouts::events(EventPayoutState::CancellationRequested)->count() ?: null)
                ->badgeColor('warning'),
            'paid' => $this->stateTab(__('Paid'), EventPayoutState::Paid),
            'all' => Tab::make(__('All')),
        ];
    }

    /**
     * What waits for an answer first; then the events nobody asked for yet.
     */
    public function getDefaultActiveTab(): string|int|null
    {
        return match (true) {
            EventPayouts::events(EventPayoutState::Requested)->exists() => 'requested',
            EventPayouts::events(EventPayoutState::CancellationRequested)->exists() => 'cancelled',
            EventPayouts::events(EventPayoutState::NotRequested)->exists() => 'not_requested',
            default => 'requested',
        };
    }

    /**
     * @param  EventPayoutState|list<EventPayoutState>  $states
     * @param  string|null  $countColor  shows how many are waiting
     */
    private function stateTab(string $label, EventPayoutState|array $states, ?string $countColor = null): Tab
    {
        $states = Arr::wrap($states);

        $tab = Tab::make($label)->modifyQueryUsing(fn (Builder $query) => $query->where(function (Builder $query) use ($states) {
            foreach ($states as $state) {
                $query->orWhereIn('events.id', EventPayouts::events($state)->select('events.id'));
            }
        }));

        return $countColor === null ? $tab : $tab
            ->badge(fn () => array_sum(array_map(fn (EventPayoutState $state) => EventPayouts::events($state)->count(), $states)) ?: null)
            ->badgeColor($countColor);
    }
}
