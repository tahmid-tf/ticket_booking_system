<?php

namespace App\Filament\Resources\Events;

use App\Enums\EventStatus;
use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Support\Audit\AuditTrail;
use App\Support\Events\EventPublisher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Event moderation: review queue, featuring and cancelling.
 */
class EventResource extends Resource
{
    use RestrictedToSupportAdmins;
    use TranslatesModelLabels;

    protected static ?string $model = Event::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return __('Organizations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Event review');
    }

    public static function getNavigationBadge(): ?string
    {
        $inReview = Event::where('status', EventStatus::InReview)->count();

        return $inReview > 0 ? (string) $inReview : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('organization'))
            ->defaultSort('submitted_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->wrap(),
                TextColumn::make('organization.name')->label(__('Organizer'))->searchable(),
                TextColumn::make('organization.kyc_status')->label(__('Verification'))->badge(),
                TextColumn::make('status')->badge()->sortable(),
                IconColumn::make('is_featured')->label(__('Featured'))->boolean(),
                TextColumn::make('starts_at')->dateTime(timezone: config('brand.display_timezone'))->sortable(),
                TextColumn::make('submitted_at')->label(__('Submitted'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(EventStatus::class)->default(EventStatus::InReview->value),
                TernaryFilter::make('is_featured')->label(__('Featured')),
            ])
            ->recordActions([
                Action::make('details')
                    ->label(__('Details'))
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (Event $record) => $record->title)
                    ->modalSubmitAction(false)
                    ->modalContent(fn (Event $record) => view('filament.event-review', ['event' => $record->load(['ticketTypes', 'venue', 'category'])])),
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Event $record) => $record->status === EventStatus::InReview)
                    ->authorize(fn (Event $record) => auth()->user()->can('review', $record))
                    ->action(function (Event $record) {
                        app(EventPublisher::class)->approve($record, auth()->user());
                        AuditTrail::record($record->organization, auth()->user(), 'admin.event.approve', $record, byAdmin: true);

                        Notification::make()->title(__(':title is live.', ['title' => $record->title]))->success()->send();
                    }),
                Action::make('reject')
                    ->label(__('Send back'))
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->schema([Textarea::make('notes')->label(__('What the organizer should change'))->required()->maxLength(1000)])
                    ->visible(fn (Event $record) => $record->status === EventStatus::InReview)
                    ->authorize(fn (Event $record) => auth()->user()->can('review', $record))
                    ->action(function (Event $record, array $data) {
                        app(EventPublisher::class)->reject($record, auth()->user(), $data['notes']);
                        AuditTrail::record($record->organization, auth()->user(), 'admin.event.reject', $record, ['notes' => $data['notes']], byAdmin: true);

                        Notification::make()->title(__('Sent back to the organizer.'))->warning()->send();
                    }),
                Action::make('view_on_site')
                    ->label(__('View on site'))
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Event $record) => route('events.show', $record), shouldOpenInNewTab: true)
                    ->visible(fn (Event $record) => in_array($record->status, [EventStatus::Published, EventStatus::Ended], true)),
                Action::make('feature')
                    ->label(fn (Event $record) => $record->is_featured ? __('Unfeature') : __('Feature'))
                    ->icon(fn (Event $record) => $record->is_featured ? 'heroicon-o-star' : 'heroicon-s-star')
                    ->color('warning')
                    ->visible(fn (Event $record) => $record->status === EventStatus::Published)
                    ->authorize(fn (Event $record) => auth()->user()->can('review', $record))
                    ->action(function (Event $record) {
                        $record->update(['is_featured' => ! $record->is_featured]);
                        activity('events')->causedBy(auth()->user())->performedOn($record)->log($record->is_featured ? 'event_featured' : 'event_unfeatured');
                        AuditTrail::record($record->organization, auth()->user(), $record->is_featured ? 'admin.event.feature' : 'admin.event.unfeature', $record, byAdmin: true);

                        Notification::make()->title($record->is_featured ? __('Featured on the home page.') : __('Removed from featured.'))->success()->send();
                    }),
                Action::make('cancel')
                    ->label(__('Cancel event'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->modalDescription(__('Every buyer is refunded in full, including fees. This cannot be undone.'))
                    ->schema([Textarea::make('reason')->label(__('Reason (shown to buyers)'))->required()->maxLength(500)])
                    ->visible(fn (Event $record) => $record->isLive())
                    ->authorize(fn (Event $record) => auth()->user()->can('review', $record))
                    ->action(function (Event $record, array $data) {
                        app(EventPublisher::class)->cancel($record, auth()->user(), $data['reason']);
                        AuditTrail::record($record->organization, auth()->user(), 'admin.event.cancel', $record, ['reason' => $data['reason']], byAdmin: true);

                        Notification::make()->title(__(':title is cancelled. Buyers are being refunded.', ['title' => $record->title]))->warning()->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvents::route('/'),
        ];
    }
}
