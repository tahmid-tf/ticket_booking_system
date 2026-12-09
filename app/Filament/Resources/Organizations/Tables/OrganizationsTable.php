<?php

namespace App\Filament\Resources\Organizations\Tables;

use App\Enums\KycStatus;
use App\Filament\Resources\Organizations\KycActions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class OrganizationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('kyc_submitted_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('legal_name')->toggleable()->searchable(),
                TextColumn::make('kyc_status')->label(__('Verification'))->badge()->sortable(),
                TextColumn::make('kyc_submitted_at')->label(__('Submitted'))->since()->sortable(),
                TextColumn::make('email')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('kyc_status')->label(__('Verification'))->options(KycStatus::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                KycActions::approve(),
                KycActions::reject(),
            ]);
    }
}
