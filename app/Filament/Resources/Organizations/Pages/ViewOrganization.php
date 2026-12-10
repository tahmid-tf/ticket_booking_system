<?php

namespace App\Filament\Resources\Organizations\Pages;

use App\Filament\Concerns\ChecksStaffRoles;
use App\Filament\Resources\Organizations\KycActions;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Models\Organization;
use App\Support\Admin\Impersonation;
use App\Support\Money;
use App\Support\Payouts\PayoutLedger;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewOrganization extends ViewRecord
{
    protected static string $resource = OrganizationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            KycActions::approve(),
            KycActions::reject(),
            Action::make('impersonate')
                ->label(__('Sign in as owner'))
                ->icon('heroicon-o-user-circle')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('You will see the organizer dashboard as the owner. Account, payout and team changes are turned off, and this is logged.'))
                ->visible(fn (Organization $record) => ChecksStaffRoles::canImpersonate() && $record->owner() !== null)
                ->action(function (Organization $record) {
                    app(Impersonation::class)->start(auth()->user(), $record->owner());

                    return redirect()->route('organizer.dashboard');
                }),
            Action::make('adjust')
                ->label(__('Ledger adjustment'))
                ->icon('heroicon-o-scale')
                ->color('gray')
                ->visible(fn () => ChecksStaffRoles::canMoveMoney())
                ->modalDescription(fn (Organization $record) => __('Current balance: :amount', ['amount' => Money::format($record->balance())]))
                ->schema([
                    Radio::make('direction')->label(__('Type'))->options(['credit' => __('Credit (add money)'), 'debit' => __('Debit (take money)')])->default('credit')->required(),
                    TextInput::make('amount')->label(__('Amount in taka'))->numeric()->minValue(0.01)->step(0.01)->prefix('৳')->required(),
                    Textarea::make('reason')->label(__('Reason (shown on the organizer\'s statement)'))->required()->maxLength(255),
                ])
                ->action(function (Organization $record, array $data) {
                    $paisa = Money::fromTaka(number_format((float) $data['amount'], 2, '.', ''));
                    app(PayoutLedger::class)->adjust($record, $data['direction'] === 'debit' ? -$paisa : $paisa, $data['reason'], auth()->user());

                    Notification::make()->title(__('Adjustment booked.'))->success()->send();
                }),
        ];
    }
}
