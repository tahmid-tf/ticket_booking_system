<?php

namespace App\Filament\Resources\Settlements;

use App\Enums\SettlementStatus;
use App\Filament\Concerns\RestrictedToFinanceAdmins;
use App\Filament\Resources\Settlements\Pages\ListSettlements;
use App\Filament\Support\BillingFields;
use App\Models\Settlement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Event settlements created by `settlements:create`. Finance checks each one
 * before its payout can be marked paid.
 */
class SettlementResource extends Resource
{
    use RestrictedToFinanceAdmins;

    protected static ?string $model = Settlement::class;

    protected static ?int $navigationSort = 0;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    public static function getNavigationBadge(): ?string
    {
        $pending = Settlement::where('status', SettlementStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['organization', 'event']))
            ->columns([
                TextColumn::make('organization.name')->label(__('Organizer'))->searchable(),
                TextColumn::make('event.title')->label(__('Event'))->searchable()->wrap(),
                BillingFields::moneyColumn('gross'),
                BillingFields::moneyColumn('platform_fee')->label(__('Platform fee'))->toggleable(isToggledHiddenByDefault: true),
                BillingFields::moneyColumn('vat')->label(__('VAT'))->toggleable(isToggledHiddenByDefault: true),
                BillingFields::moneyColumn('refunds'),
                BillingFields::moneyColumn('net'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('created_at')->label(__('Created'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(SettlementStatus::cases())->mapWithKeys(fn (SettlementStatus $status) => [$status->value => ucfirst(str_replace('_', ' ', $status->value))]))->default(SettlementStatus::Pending->value),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label(__('Approve'))
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(__('Approving lets finance pay this settlement out.'))
                    ->visible(fn (Settlement $record) => in_array($record->status, [SettlementStatus::Pending, SettlementStatus::OnHold], true))
                    ->action(function (Settlement $record) {
                        $record->update(['status' => SettlementStatus::Approved, 'approved_by' => auth()->id(), 'approved_at' => now()]);
                        activity('payouts')->causedBy(auth()->user())->performedOn($record)->log('settlement_approved');

                        Notification::make()->title(__('Settlement approved.'))->success()->send();
                    }),
                Action::make('hold')
                    ->label(__('Hold'))
                    ->icon('heroicon-o-pause-circle')
                    ->color('warning')
                    ->schema([Textarea::make('reason')->label(__('Why it is on hold'))->required()->maxLength(1000)])
                    ->visible(fn (Settlement $record) => $record->status === SettlementStatus::Pending)
                    ->action(function (Settlement $record, array $data) {
                        $record->update(['status' => SettlementStatus::OnHold]);
                        activity('payouts')->causedBy(auth()->user())->performedOn($record)->withProperties(['reason' => $data['reason']])->log('settlement_held');

                        Notification::make()->title(__('Settlement on hold.'))->warning()->send();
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
            'index' => ListSettlements::route('/'),
        ];
    }
}
