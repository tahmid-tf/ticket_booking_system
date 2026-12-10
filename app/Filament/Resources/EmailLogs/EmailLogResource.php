<?php

namespace App\Filament\Resources\EmailLogs;

use App\Enums\MessageStatus;
use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Resources\EmailLogs\Pages\ManageEmailLogs;
use App\Models\EmailLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EmailLogResource extends Resource
{
    use RestrictedToSupportAdmins;

    protected static ?string $model = EmailLog::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    public static function getNavigationGroup(): ?string
    {
        return __('Logs');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Email log');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('to')->searchable(),
                TextColumn::make('subject')->wrap()->limit(70)->searchable(),
                TextColumn::make('mailable')->formatStateUsing(fn (?string $state) => $state ? class_basename($state) : '—')->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('error')->wrap()->limit(60)->color('danger')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Sent'))->dateTime(timezone: config('brand.display_timezone'))->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(MessageStatus::class),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageEmailLogs::route('/')];
    }
}
