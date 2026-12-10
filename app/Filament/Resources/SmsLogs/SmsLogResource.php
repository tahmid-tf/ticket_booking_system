<?php

namespace App\Filament\Resources\SmsLogs;

use App\Enums\MessageStatus;
use App\Filament\Concerns\RestrictedToSupportAdmins;
use App\Filament\Resources\SmsLogs\Pages\ManageSmsLogs;
use App\Models\SmsLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SmsLogResource extends Resource
{
    use RestrictedToSupportAdmins;

    protected static ?string $model = SmsLog::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    public static function getNavigationGroup(): ?string
    {
        return __('Logs');
    }

    public static function getModelLabel(): string
    {
        return __('SMS');
    }

    public static function getPluralModelLabel(): string
    {
        return __('SMS log');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('to')->searchable()->fontFamily('mono'),
                TextColumn::make('message')->wrap()->limit(80)->searchable(),
                TextColumn::make('segments')->label(__('Parts'))->numeric(),
                TextColumn::make('driver')->badge()->color('gray'),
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
        return ['index' => ManageSmsLogs::route('/')];
    }
}
