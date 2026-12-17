<?php

namespace App\Filament\Resources\Payouts;

use App\Enums\PayoutStatus;
use App\Filament\Concerns\RestrictedToFinanceAdmins;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Payouts\Pages\ListPayouts;
use App\Filament\Support\BillingFields;
use App\Models\Payout;
use App\Support\Audit\AuditTrail;
use App\Support\Money;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutLedger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Payouts waiting to be sent. Finance transfers the money by bank or bKash,
 * then records the transaction reference here, which books it on the ledger.
 */
class PayoutResource extends Resource
{
    use RestrictedToFinanceAdmins {
        canAccess as financeCanAccess;
    }
    use TranslatesModelLabels;

    /**
     * Hidden until the admin money pages are switched on (features.admin_money).
     */
    public static function canAccess(): bool
    {
        return config('features.admin_money') && static::financeCanAccess();
    }

    protected static ?string $model = Payout::class;

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function getNavigationLabel(): string
    {
        return __('Payouts to send');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Payout::whereIn('status', [PayoutStatus::Pending, PayoutStatus::Processing])->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['organization', 'account', 'settlement.event']))
            ->columns([
                TextColumn::make('organization.name')->label(__('Organizer'))->searchable(),
                TextColumn::make('settlement.event.title')->label(__('Settlement for'))->placeholder(__('Requested by organizer'))->wrap(),
                BillingFields::moneyColumn('amount'),
                TextColumn::make('account.type')->label(__('Method'))->badge(),
                TextColumn::make('account.display_hint')->label(__('Account')),
                TextColumn::make('settlement.status')->label(__('Settlement'))->badge()->placeholder('—'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('reference')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Created'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(PayoutStatus::class)->default(PayoutStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('details')
                    ->label(__('Account details'))
                    ->icon('heroicon-o-eye')
                    ->modalSubmitAction(false)
                    ->modalContent(function (Payout $record) {
                        // Bank and wallet numbers are sensitive: record who looked.
                        activity('payouts')->causedBy(auth()->user())->performedOn($record)->log('payout_account_viewed');

                        return view('filament.payout-account', ['payout' => $record]);
                    })
                    ->visible(fn (Payout $record) => $record->isOpen()),
                Action::make('paid')
                    ->label(__('Mark paid'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->schema([TextInput::make('reference')->label(__('Bank or bKash transaction reference'))->required()->maxLength(120)])
                    ->visible(fn (Payout $record) => $record->isOpen())
                    ->action(function (Payout $record, array $data, Action $action) {
                        try {
                            app(PayoutLedger::class)->markPaid($record, $data['reference'], auth()->user());
                        } catch (PayoutException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                            $action->halt();
                        }

                        activity('payouts')->causedBy(auth()->user())->performedOn($record)->withProperties(['reference' => $data['reference']])->log('payout_paid');
                        AuditTrail::record($record->organization, auth()->user(), 'admin.payout.paid', $record, ['amount' => Money::format($record->amount), 'reference' => $data['reference']], byAdmin: true);
                        Notification::make()->title(__('Payout recorded.'))->success()->send();
                    }),
                Action::make('failed')
                    ->label(__('Mark failed'))
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->schema([Textarea::make('reason')->label(__('What went wrong (shown to the organizer)'))->required()->maxLength(500)])
                    ->visible(fn (Payout $record) => $record->isOpen())
                    ->action(function (Payout $record, array $data) {
                        app(PayoutLedger::class)->markFailed($record, $data['reason'], auth()->user());
                        activity('payouts')->causedBy(auth()->user())->performedOn($record)->withProperties(['reason' => $data['reason']])->log('payout_failed');
                        AuditTrail::record($record->organization, auth()->user(), 'admin.payout.failed', $record, ['amount' => Money::format($record->amount), 'reason' => $data['reason']], byAdmin: true);

                        Notification::make()->title(__('Payout marked as failed. The money is available to the organizer again.'))->warning()->send();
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
            'index' => ListPayouts::route('/'),
        ];
    }
}
