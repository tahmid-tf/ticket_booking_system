<?php

namespace App\Filament\Resources\ScanLogs;

use App\Enums\ScanResult;
use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Resources\ScanLogs\Pages\ManageScanLogs;
use App\Models\Organization;
use App\Models\ScanLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every ticket scan with the person who held the scanner login at that moment.
 * Shared scanner accounts change hands, so the name and phone are the ones
 * saved with the scan, not the account's current details.
 */
class ScanLogResource extends Resource
{
    use RestrictedToSupportAdmins;

    protected static ?string $model = ScanLog::class;

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    public static function getNavigationGroup(): ?string
    {
        return __('Logs');
    }

    public static function getModelLabel(): string
    {
        return __('Scan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Scanner history');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['event.organization', 'ticket', 'user', 'device']))
            ->defaultSort('scanned_at', 'desc')
            ->columns([
                TextColumn::make('scanned_at')->label(__('Time'))->dateTime(timezone: config('brand.display_timezone'))->sortable(),
                TextColumn::make('scanner_name')->label(__('Scanned by'))
                    ->description(fn (ScanLog $record): ?string => $record->scanner_phone)
                    ->placeholder(fn (ScanLog $record): ?string => $record->device?->name ?? '—')
                    ->searchable(['scanner_name', 'scanner_phone']),
                TextColumn::make('user.email')->label(__('Login'))->fontFamily('mono')->placeholder('—')->searchable()->toggleable(),
                TextColumn::make('event.organization.name')->label(__('Organizer')),
                TextColumn::make('event.title')->label(__('Event'))->wrap()->limit(40),
                TextColumn::make('ticket.number')->label(__('Ticket'))->fontFamily('mono')->placeholder('—')->searchable(),
                TextColumn::make('result')->label(__('Result'))->badge()
                    ->formatStateUsing(fn (ScanResult $state): string => self::resultLabel($state))
                    ->color(fn (ScanResult $state): string => match ($state) {
                        ScanResult::Valid => 'success',
                        ScanResult::AlreadyUsed => 'warning',
                        default => 'danger',
                    }),
                IconColumn::make('was_offline')->label(__('Offline'))->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('organization')->label(__('Organizer'))
                    ->options(fn () => Organization::query()->whereHas('events.scanLogs')->orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, $id) => $query->whereHas('event', fn (Builder $event) => $event->where('organization_id', $id))))
                    ->searchable(),
                SelectFilter::make('event')->label(__('Event'))->relationship('event', 'title')->searchable(),
                SelectFilter::make('result')->label(__('Result'))
                    ->options(collect(ScanResult::cases())->mapWithKeys(fn (ScanResult $result) => [$result->value => self::resultLabel($result)])->all()),
            ]);
    }

    public static function resultLabel(ScanResult $result): string
    {
        return match ($result) {
            ScanResult::Valid => __('Checked in'),
            ScanResult::AlreadyUsed => __('Already checked in'),
            ScanResult::Invalid => __('Not a ticket'),
            ScanResult::WrongEvent => __('Wrong event'),
            ScanResult::Void => __('Cancelled ticket'),
            ScanResult::Expired => __('Expired code'),
            ScanResult::EventEnded => __('Event has ended'),
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageScanLogs::route('/')];
    }
}
