<?php

namespace App\Filament\Resources\Refunds;

use App\Enums\RefundStatus;
use App\Filament\Concerns\ChecksStaffRoles;
use App\Filament\Concerns\TranslatesModelLabels;
use App\Filament\Resources\Refunds\Pages\ManageRefunds;
use App\Filament\Support\BillingFields;
use App\Filament\Support\ConfirmStep;
use App\Models\Refund;
use App\Support\Audit\AuditTrail;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Refunds;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * All refunds. Payment methods without a refund API (EPS) wait here until
 * finance sends the money by hand and records the reference.
 */
class RefundResource extends Resource
{
    use TranslatesModelLabels;

    protected static ?string $model = Refund::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    /**
     * Hidden until the admin refunds page is switched on (features.admin_money).
     */
    public static function canAccess(): bool
    {
        return config('features.admin_money') && parent::canAccess();
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Money');
    }

    public static function getNavigationLabel(): string
    {
        return __('Refunds to send');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = Refund::where('status', RefundStatus::Pending)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    /**
     * Let finance record the reference for a pending manual refund after sending the money.
     * This action records the transfer without sending a second refund.
     */
    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['order:id,ulid,reference,buyer_name,buyer_phone', 'payment:id,gateway,gateway_txn_id', 'requester:id,name']))
            ->columns([
                TextColumn::make('order.reference')->label(__('Order'))->fontFamily('mono')->searchable(),
                TextColumn::make('order.buyer_name')->label(__('Buyer'))->description(fn (Refund $record) => $record->order?->buyer_phone),
                BillingFields::moneyColumn('amount'),
                TextColumn::make('payment.gateway')->label(__('Method'))->badge()->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('reason')->wrap()->limit(60),
                TextColumn::make('requester.name')->label(__('By'))->placeholder(__('System')),
                TextColumn::make('gateway_refund_id')->label(__('Reference'))->fontFamily('mono')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Created'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(RefundStatus::class),
            ])
            ->recordActions([
                Action::make('mark_refunded')
                    ->label(__('Mark refunded'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Refund $record) => $record->status === RefundStatus::Pending && ChecksStaffRoles::canMoveMoney())
                    ->modalDescription(__('Send the money to the buyer first, then record the transfer reference.'))
                    ->modalSubmitActionLabel(__('Yes, mark refunded'))
                    ->steps([
                        Step::make('refund')->label(__('Refund'))->schema([
                            TextInput::make('reference')->label(__('Transfer reference'))->required()->maxLength(100),
                        ]),
                        ConfirmStep::make(fn (Refund $record, Get $get) => [
                            __('Amount') => Money::format($record->amount),
                            __('Buyer') => $record->order?->buyer_name,
                            __('Transfer reference') => $get('reference'),
                        ], __('Only continue if the money has really been sent. This cannot be undone.')),
                    ])
                    ->action(function (Refund $record, array $data, Action $action) {
                        try {
                            app(Refunds::class)->markSentManually($record, $data['reference'], auth()->user());
                        } catch (CheckoutException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();
                            $action->halt();
                        }

                        // The table loads only a few order columns, so fetch the order whole.
                        $order = $record->order()->with('organization')->first();

                        if ($order?->organization) {
                            AuditTrail::record($order->organization, auth()->user(), 'admin.refund.sent', $order, ['amount' => Money::format($record->amount), 'reference' => $data['reference']], byAdmin: true);
                        }

                        Notification::make()->title(__('Refund marked as sent.'))->success()->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ManageRefunds::route('/')];
    }
}
