<?php

namespace App\Filament\Resources\Payouts;

use App\Enums\EventPayoutState;
use App\Filament\Concerns\RestrictedToFinanceAdmins;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Filament\Resources\Payouts\Pages\ViewPayout;
use App\Models\Event;
use App\Support\Money;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutBreakdown;
use App\Support\Payouts\PayoutCalculator;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;
use WeakMap;

/**
 * Payouts by finished event: requests to review, and events that ended
 * without one. Opening an event shows the full calculation to check before
 * paying or rejecting.
 */
class PayoutResource extends Resource
{
    use RestrictedToFinanceAdmins {
        canAccess as financeCanAccess;
    }

    protected static ?string $model = Event::class;

    protected static ?string $slug = 'payouts';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    /** @var WeakMap<Event, PayoutBreakdown>|null */
    private static ?WeakMap $breakdowns = null;

    /**
     * Hidden while payouts are switched off (features.organizer_payouts).
     */
    public static function canAccess(): bool
    {
        return config('features.organizer_payouts') && static::financeCanAccess();
    }

    /**
     * Finance staff review payouts without being event reviewers, so the event
     * policy does not apply here. Nothing about the event can be changed.
     */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return in_array($action, ['viewAny', 'view'], true) && static::canAccess() ? Response::allow() : Response::deny();
    }

    public static function getNavigationLabel(): string
    {
        return __('Payouts');
    }

    public static function getModelLabel(): string
    {
        return __('payout');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payouts');
    }

    public static function getNavigationBadge(): ?string
    {
        $requests = EventPayouts::events(EventPayoutState::Requested)->count();

        return $requests > 0 ? (string) $requests : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Requests to review');
    }

    /**
     * @return Builder<Event>
     */
    public static function getEloquentQuery(): Builder
    {
        return EventPayouts::events();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['organization', 'latestPayout', 'payouts'])->orderByRaw('coalesce(events.ends_at, events.starts_at) desc'))
            ->recordUrl(fn (Event $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('title')
                    ->label(__('Event'))
                    ->description(fn (Event $record) => $record->organization?->name)
                    ->weight(FontWeight::SemiBold)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->where('events.title', 'like', "%{$search}%")
                        ->orWhereHas('organization', fn (Builder $organization) => $organization->where('name', 'like', "%{$search}%"))))
                    ->wrap(),
                TextColumn::make('ended')
                    ->label(__('Ended'))
                    ->state(fn (Event $record) => $record->ends_at ?? $record->starts_at)
                    ->dateTime('j M Y', config('brand.display_timezone'))
                    ->description(fn (Event $record) => ($record->ends_at ?? $record->starts_at)?->diffForHumans()),
                TextColumn::make('state')
                    ->label(__('Status'))
                    ->state(fn (Event $record) => app(EventPayouts::class)->state($record, self::breakdown($record)))
                    ->badge(),
                TextColumn::make('requested')
                    ->label(__('Requested'))
                    ->state(fn (Event $record) => $record->latestPayout?->requested_by === null ? null : $record->latestPayout->created_at)
                    ->since()
                    ->placeholder('—'),
                TextColumn::make('paid')
                    ->label(__('Paid'))
                    ->state(fn (Event $record) => (int) $record->payouts->whereNotNull('paid_at')->sum('amount'))
                    ->formatStateUsing(fn (int $state) => $state === 0 ? '—' : Money::format($state))
                    ->alignEnd(),
                TextColumn::make('due')
                    ->label(__('To pay'))
                    ->state(fn (Event $record) => self::breakdown($record)->net > 0 ? max(0, self::breakdown($record)->payable()) : 0)
                    ->formatStateUsing(fn (int $state) => $state === 0 ? '—' : Money::format($state))
                    ->weight(FontWeight::Bold)
                    ->alignEnd(),
            ])
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading(__('Nothing here'))
            ->emptyStateDescription(__('Finished events with ticket sales appear on this page.'));
    }

    /**
     * A row reads its figures in several columns; work them out once.
     */
    private static function breakdown(Event $event): PayoutBreakdown
    {
        self::$breakdowns ??= new WeakMap;

        return self::$breakdowns[$event] ??= app(PayoutCalculator::class)->forEvent($event);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayouts::route('/'),
            'view' => ViewPayout::route('/{record}'),
        ];
    }
}
