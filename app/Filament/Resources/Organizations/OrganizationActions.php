<?php

namespace App\Filament\Resources\Organizations;

use App\Enums\KycStatus;
use App\Filament\Support\ConfirmStep;
use App\Models\Organization;
use App\Support\Admin\AdminMode;
use App\Support\Audit\AuditTrail;
use App\Support\Billing\OrganizationFees;
use App\Support\Money;
use App\Support\Payouts\PayoutLedger;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;

/**
 * Share organization actions between the admin list and details page. Record changes in the
 * audit log.
 */
final class OrganizationActions
{
    public static function canRunOrganizations(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(AdminMode::ROLES);
    }

    /**
     * Opens the organizer panel for this organization with full owner access.
     */
    public static function open(): Action
    {
        return Action::make('open')
            ->label(__('Open organizer panel'))
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->color('primary')
            ->visible(fn () => self::canRunOrganizations())
            ->disabled(fn (Organization $record) => ! $record->hasCompletedOnboarding() || $record->trashed())
            ->tooltip(fn (Organization $record) => $record->hasCompletedOnboarding() ? null : __('This organization has not finished setting up yet.'))
            ->requiresConfirmation()
            ->modalHeading(fn (Organization $record) => __('Open :name?', ['name' => $record->name]))
            ->modalDescription(__('You will work in their organizer panel with full owner access. Everything you change is recorded in the audit log, which the organization can see.'))
            ->modalSubmitActionLabel(__('Open'))
            ->action(function (Organization $record) {
                app(AdminMode::class)->start(auth()->user(), $record);

                return redirect()->route('organizer.dashboard');
            });
    }

    /**
     * Blank fields inherit platform defaults, while zero sets an explicit fee of zero.
     * Existing listings keep their prices unless staff opt in to updating them.
     */
    public static function fees(): Action
    {
        return Action::make('fees')
            ->label(__('Fees'))
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->visible(fn () => self::canRunOrganizations())
            ->modalHeading(fn (Organization $record) => __('Fees for :name', ['name' => $record->name]))
            ->modalDescription(__('Leave a field empty to use the platform default. Buyers pay these on top of the ticket price.'))
            ->fillForm(fn (Organization $record) => [
                'service_charge' => $record->service_charge === null ? null : $record->service_charge / 100,
                'gateway_fee' => $record->gateway_fee_bps === null ? null : $record->gateway_fee_bps / 100,
                'apply_to_events_on_sale' => false,
            ])
            ->modalSubmitActionLabel(__('Yes, save fees'))
            ->steps([
                Step::make('fees')->label(__('Fees'))->schema([
                    TextInput::make('service_charge')
                        ->label(__('Service charge per ticket'))
                        ->prefix('৳')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100000)
                        ->step(0.01)
                        ->placeholder(fn () => (int) config('fees.service_charge') / 100)
                        ->helperText(fn () => __('Default: :amount', ['amount' => Money::format((int) config('fees.service_charge'))])),
                    TextInput::make('gateway_fee')
                        ->label(__('Gateway fee'))
                        ->suffix('%')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(20)
                        ->step(0.01)
                        ->placeholder(fn () => (int) config('fees.gateway_fee_bps') / 100)
                        ->helperText(fn () => __('Default: :rate%', ['rate' => (int) config('fees.gateway_fee_bps') / 100])),
                    Toggle::make('apply_to_events_on_sale')
                        ->label(__('Also change prices of events already on sale'))
                        ->helperText(__('Off: only events published from now on use the new fees. Paid orders never change.')),
                ]),
                ConfirmStep::make(function (Organization $record, Get $get) {
                    $after = (clone $record)->fill(self::typedFees($get('service_charge'), $get('gateway_fee')));

                    return [
                        __('Organizer') => $record->name,
                        __('Service charge per ticket') => Money::format($record->serviceCharge()).' → '.Money::format($after->serviceCharge()),
                        __('Gateway fee') => ($record->gatewayFeeBps() / 100).'% → '.($after->gatewayFeeBps() / 100).'%',
                        __('Events already on sale') => $get('apply_to_events_on_sale') ? __('Prices change now') : __('Keep their prices'),
                    ];
                }, __('Buyers pay the new fees from their next purchase. Paid orders never change.')),
            ])
            ->action(function (Organization $record, array $data) {
                $before = ['service_charge' => $record->serviceCharge(), 'gateway_fee_bps' => $record->gatewayFeeBps()];

                $record->update(self::typedFees($data['service_charge'], $data['gateway_fee']));

                $updated = $data['apply_to_events_on_sale'] ? OrganizationFees::applyToEventsOnSale($record) : 0;

                AuditTrail::record($record, auth()->user(), 'admin.fees.update', $record, [
                    'service_charge' => Money::format($before['service_charge']).' → '.Money::format($record->serviceCharge()),
                    'gateway_fee' => ($before['gateway_fee_bps'] / 100).'% → '.($record->gatewayFeeBps() / 100).'%',
                    'uses_default' => ! $record->hasCustomFees(),
                    'events_on_sale_updated' => $updated,
                ], byAdmin: true);

                Notification::make()
                    ->title(__('Fees saved for :name.', ['name' => $record->name]))
                    ->body($data['apply_to_events_on_sale'] ? trans_choice('{0} No events on sale to update.|{1} 1 event on sale now uses the new fees.|[2,*] :count events on sale now use the new fees.', $updated, ['count' => $updated]) : null)
                    ->success()
                    ->send();
            });
    }

    /**
     * Fees as typed, in paisa and basis points; null uses the platform default.
     *
     * @return array{service_charge: int|null, gateway_fee_bps: int|null}
     */
    private static function typedFees(int|float|string|null $serviceCharge, int|float|string|null $gatewayFee): array
    {
        return [
            'service_charge' => blank($serviceCharge) ? null : self::typedAmount($serviceCharge),
            'gateway_fee_bps' => blank($gatewayFee) ? null : (int) round((float) $gatewayFee * 100),
        ];
    }

    private static function typedAmount(int|float|string|null $taka): int
    {
        return Money::fromTaka(number_format((float) $taka, 2, '.', ''));
    }

    public static function approveKyc(): Action
    {
        return Action::make('approveKyc')
            ->label(__('Approve verification'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalDescription(__('The organizer can publish events once verified.'))
            ->visible(fn (Organization $record) => $record->hasSubmittedKyc() && $record->kyc_status !== KycStatus::Verified)
            ->authorize(fn (Organization $record) => auth()->user()->can('reviewKyc', $record))
            ->action(function (Organization $record) {
                $record->approveKyc(auth()->user());
                AuditTrail::record($record, auth()->user(), 'admin.kyc.approve', $record, byAdmin: true);

                Notification::make()->title(__(':name is verified.', ['name' => $record->name]))->success()->send();
            });
    }

    /**
     * Require a reason the organizer can read when correcting the verification documents
     * for another review.
     */
    public static function rejectKyc(): Action
    {
        return Action::make('rejectKyc')
            ->label(__('Reject verification'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->schema([Textarea::make('reason')->label(__('Reason shown to the organizer'))->required()->maxLength(1000)])
            ->visible(fn (Organization $record) => $record->hasSubmittedKyc() && $record->kyc_status !== KycStatus::Rejected)
            ->authorize(fn (Organization $record) => auth()->user()->can('reviewKyc', $record))
            ->action(function (Organization $record, array $data) {
                $record->rejectKyc(auth()->user(), $data['reason']);
                AuditTrail::record($record, auth()->user(), 'admin.kyc.reject', $record, ['reason' => $data['reason']], byAdmin: true);

                Notification::make()->title(__('Verification rejected.'))->warning()->send();
            });
    }

    /**
     * Credits or debits the organization's balance, for corrections finance agrees with them.
     */
    public static function adjustBalance(): Action
    {
        return Action::make('adjust')
            ->label(__('Balance adjustment'))
            ->icon('heroicon-o-scale')
            ->color('gray')
            ->visible(fn () => (bool) auth()->user()?->hasAnyRole(['super_admin', 'admin', 'finance']))
            ->modalDescription(fn (Organization $record) => __('Current balance: :amount', ['amount' => Money::format($record->balance())]))
            ->modalSubmitActionLabel(__('Yes, change balance'))
            ->steps([
                Step::make('adjustment')->label(__('Balance adjustment'))->schema([
                    Radio::make('direction')->label(__('Type'))->options(['credit' => __('Credit (add money)'), 'debit' => __('Debit (take money)')])->default('credit')->required(),
                    TextInput::make('amount')->label(__('Amount in taka'))->numeric()->minValue(0.01)->step(0.01)->prefix('৳')->required(),
                    Textarea::make('reason')->label(__('Reason (shown on the organizer\'s statement)'))->required()->maxLength(255),
                ]),
                ConfirmStep::make(function (Organization $record, Get $get) {
                    $paisa = self::typedAmount($get('amount'));
                    $balance = $record->balance();

                    return [
                        __('Organizer') => $record->name,
                        $get('direction') === 'debit' ? __('Take from balance') : __('Add to balance') => Money::format($paisa),
                        __('Balance') => Money::format($balance).' → '.Money::format($get('direction') === 'debit' ? $balance - $paisa : $balance + $paisa),
                        __('Reason') => $get('reason'),
                    ];
                }, __('This changes what the organizer is paid next. It cannot be deleted, only corrected with another adjustment.')),
            ])
            ->action(function (Organization $record, array $data) {
                $paisa = self::typedAmount($data['amount']);
                app(PayoutLedger::class)->adjust($record, $data['direction'] === 'debit' ? -$paisa : $paisa, $data['reason'], auth()->user());
                AuditTrail::record($record, auth()->user(), 'admin.balance.adjust', $record, [
                    'type' => $data['direction'],
                    'amount' => Money::format($paisa),
                    'reason' => $data['reason'],
                ], byAdmin: true);

                Notification::make()->title(__('Adjustment booked.'))->success()->send();
            });
    }
}
