<?php

namespace App\Filament\Resources\AuditLog;

use App\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Models\AuditEntry as Activity;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditActions;
use App\Support\Audit\AuditEntries;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The same audit log organizations see, across every organization. Entries
 * are read-only.
 */
class AuditLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'audit-log';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin']);
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Organizations');
    }

    public static function getNavigationLabel(): string
    {
        return __('Audit log');
    }

    public static function getModelLabel(): string
    {
        return __('audit entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Audit log');
    }

    public static function getEloquentQuery(): Builder
    {
        return AuditEntries::query()->with(['causer', 'organization']);
    }

    /**
     * Use the actor name saved in the audit entry when the user record is unavailable so
     * older changes can still be attributed.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('updated_at')->label(__('When'))->dateTime()->sortable()->description(fn (Activity $record) => $record->updated_at?->diffForHumans()),
                TextColumn::make('organization.name')->label(__('Organization'))->searchable()->placeholder('—'),
                TextColumn::make('causer.name')
                    ->label(__('Who'))
                    ->state(fn (Activity $record) => $record->causer?->name ?? $record->properties['actor'] ?? __('System')),
                TextColumn::make('by_admin')
                    ->label(__('Made by'))
                    ->state(fn (Activity $record) => ($record->properties['by_admin'] ?? false) ? __('Platform admin') : __('Organization team'))
                    ->badge()
                    ->color(fn (Activity $record) => ($record->properties['by_admin'] ?? false) ? 'warning' : 'gray')
                    ->icon(fn (Activity $record) => ($record->properties['by_admin'] ?? false) ? Heroicon::ShieldCheck : Heroicon::UserGroup),
                TextColumn::make('description')
                    ->label(__('What'))
                    ->formatStateUsing(fn (string $state) => AuditActions::label($state))
                    ->description(fn (Activity $record) => $record->properties['subject'] ?? null)
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('organization_id')->label(__('Organization'))->options(fn () => Organization::orderBy('name')->pluck('name', 'id'))->searchable(),
                TernaryFilter::make('by_admin')
                    ->label(__('Made by'))
                    ->trueLabel(__('Platform admins'))
                    ->falseLabel(__('Organization teams'))
                    ->queries(
                        true: fn (Builder $query) => $query->where('properties->by_admin', true),
                        false: fn (Builder $query) => $query->where('properties->by_admin', false),
                    ),
                SelectFilter::make('causer_id')
                    ->label(__('Admin'))
                    ->options(fn () => User::whereHas('roles', fn (Builder $roles) => $roles->whereIn('name', ['super_admin', 'admin']))->orderBy('name')->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, $id) => $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))),
                Filter::make('date')
                    ->schema([DatePicker::make('from')->label(__('From')), DatePicker::make('until')->label(__('Until'))])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDate('updated_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDate('updated_at', '<=', $date))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('updated_at')->label(__('When'))->dateTime(),
            TextEntry::make('organization.name')->label(__('Organization'))->placeholder('—'),
            TextEntry::make('who')->label(__('Who'))->state(fn (Activity $record) => AuditEntries::present($record)['actor']),
            TextEntry::make('by_admin')->label(__('Made by'))->state(fn (Activity $record) => ($record->properties['by_admin'] ?? false) ? __('Platform admin') : __('Organization team'))->badge(),
            TextEntry::make('description')->label(__('What'))->formatStateUsing(fn (string $state) => AuditActions::label($state)),
            TextEntry::make('subject')->label(__('Item'))->state(fn (Activity $record) => $record->properties['subject'] ?? null)->placeholder('—'),
            TextEntry::make('ip')->label(__('IP address'))->state(fn (Activity $record) => $record->properties['ip'] ?? null)->placeholder('—'),
            TextEntry::make('saves')->label(__('Saves'))->state(fn (Activity $record) => $record->properties['saves'] ?? 1),
            KeyValueEntry::make('details')->label(__('Details'))->state(fn (Activity $record) => array_map(fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, (array) ($record->properties['details'] ?? [])))->columnSpanFull(),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLog::route('/')];
    }
}
