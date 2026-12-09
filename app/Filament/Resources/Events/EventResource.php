<?php

namespace App\Filament\Resources\Events;

use App\Enums\EventStatus;
use App\Filament\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Support\Events\EventPublisher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Event review queue (Phase 5). Full moderation arrives in Phase 11.
 */
class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $recordTitleAttribute = 'title';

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
                TextColumn::make('starts_at')->dateTime(timezone: config('brand.display_timezone'))->sortable(),
                TextColumn::make('submitted_at')->label(__('Submitted'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(EventStatus::class)->default(EventStatus::InReview->value),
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

                        Notification::make()->title(__('Sent back to the organizer.'))->warning()->send();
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
