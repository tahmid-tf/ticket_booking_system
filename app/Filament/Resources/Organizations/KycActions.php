<?php

namespace App\Filament\Resources\Organizations;

use App\Enums\KycStatus;
use App\Models\Organization;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

/**
 * Approve / reject actions shared by the table and the view page.
 */
class KycActions
{
    public static function approve(): Action
    {
        return Action::make('approveKyc')
            ->label(__('Approve'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(__('The organizer can publish events once verified.'))
            ->visible(fn (Organization $record) => $record->hasSubmittedKyc() && $record->kyc_status !== KycStatus::Verified)
            ->authorize(fn (Organization $record) => auth()->user()->can('reviewKyc', $record))
            ->action(function (Organization $record) {
                $record->approveKyc(auth()->user());

                Notification::make()->title(__(':name is verified.', ['name' => $record->name]))->success()->send();
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectKyc')
            ->label(__('Reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->schema([
                Textarea::make('reason')
                    ->label(__('Reason shown to the organizer'))
                    ->required()
                    ->maxLength(1000),
            ])
            ->visible(fn (Organization $record) => $record->hasSubmittedKyc() && $record->kyc_status !== KycStatus::Rejected)
            ->authorize(fn (Organization $record) => auth()->user()->can('reviewKyc', $record))
            ->action(function (Organization $record, array $data) {
                $record->rejectKyc(auth()->user(), $data['reason']);

                Notification::make()->title(__('Verification rejected.'))->warning()->send();
            });
    }
}
