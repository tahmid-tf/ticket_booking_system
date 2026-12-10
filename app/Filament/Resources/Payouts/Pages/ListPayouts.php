<?php

namespace App\Filament\Resources\Payouts\Pages;

use App\Filament\Resources\Payouts\PayoutResource;
use App\Support\Payouts\PayoutTransferExport;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListPayouts extends ListRecords
{
    protected static string $resource = PayoutResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('Export for transfer'))
                ->icon('heroicon-o-arrow-down-tray')
                ->requiresConfirmation()
                ->modalDescription(fn () => trans_choice(
                    '{0} No payouts are ready to send.|{1} Download 1 payout ready to send. It moves to Processing until you mark it paid or failed.|[2,*] Download :count payouts ready to send. They move to Processing until you mark them paid or failed.',
                    $count = app(PayoutTransferExport::class)->ready()->count(),
                    ['count' => $count],
                ))
                ->action(function (): ?StreamedResponse {
                    $csv = app(PayoutTransferExport::class)->export(auth()->user());

                    if ($csv === null) {
                        Notification::make()->title(__('No payouts are ready to send.'))->warning()->send();

                        return null;
                    }

                    return response()->streamDownload(fn () => print ($csv), 'payouts-'.now(config('brand.display_timezone'))->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }
}
