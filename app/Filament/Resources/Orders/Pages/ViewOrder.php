<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\RefundStatus;
use App\Filament\Concerns\ChecksStaffRoles;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Checkout\CheckoutException;
use App\Support\Checkout\Refunds;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refund')
                ->label(__('Refund'))
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (Order $record) => ChecksStaffRoles::canMoveMoney() && $record->isPaid())
                ->modalDescription(__('Money goes back to the buyer\'s original payment method and is taken from the organizer\'s balance.'))
                ->schema([
                    Radio::make('type')->label(__('Refund'))->options(['full' => __('Whole order (tickets are cancelled)'), 'partial' => __('Part of it (tickets stay valid)')])->default('full')->required()->live(),
                    Toggle::make('include_fees')->label(__('Also refund the booking fees'))->default(true)->visible(fn (Get $get) => $get('type') === 'full'),
                    TextInput::make('amount')->label(__('Amount in taka'))->numeric()->minValue(1)->step(0.01)->prefix('৳')->required()->visible(fn (Get $get) => $get('type') === 'partial'),
                    Textarea::make('reason')->label(__('Reason'))->required()->maxLength(500),
                ])
                ->action(function (Order $record, array $data, Action $action) {
                    try {
                        $refund = app(Refunds::class)->refundOrder(
                            $record,
                            $data['reason'],
                            auth()->user(),
                            includeFees: $data['type'] === 'full' && ($data['include_fees'] ?? false),
                            amount: $data['type'] === 'partial' ? Money::fromTaka(number_format((float) $data['amount'], 2, '.', '')) : null,
                        );
                    } catch (CheckoutException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                        $action->halt();

                        return;
                    }

                    activity('orders')->causedBy(auth()->user())->performedOn($record)->withProperties(['refund_id' => $refund->id, 'amount' => $refund->amount, 'reason' => $refund->reason, 'by_staff' => true])->log('order_refunded');

                    $notification = Notification::make()->title(match ($refund->status) {
                        RefundStatus::Failed => __('The payment provider refused the refund. Nothing was changed.'),
                        RefundStatus::Pending => __('Refund recorded. Send it manually, then mark it refunded in Refunds.'),
                        default => __('Refund sent to the buyer.'),
                    });
                    $refund->status === RefundStatus::Failed ? $notification->danger()->send() : $notification->success()->send();
                    $record->refresh();
                }),
        ];
    }
}
