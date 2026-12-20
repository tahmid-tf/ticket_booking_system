<?php

namespace App\Filament\Resources\Payouts\Pages;

use App\Enums\EventStatus;
use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\Resources\Payouts\PayoutResource;
use App\Filament\Support\ConfirmStep;
use App\Models\Event;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Support\Audit\AuditTrail;
use App\Support\Money;
use App\Support\Payouts\EventPayouts;
use App\Support\Payouts\PayoutBreakdown;
use App\Support\Payouts\PayoutCalculator;
use App\Support\Payouts\PayoutChecks;
use App\Support\Payouts\PayoutException;
use App\Support\Payouts\PayoutWorking;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/**
 * Review a payout or cancellation before sending money. Check the recipient, calculation and
 * history of earlier requests.
 */
class ViewPayout extends ViewRecord
{
    protected static string $resource = PayoutResource::class;

    /** The figures as they were when the admin opened the page; paying checks they still hold. */
    #[Locked]
    public string $reviewed = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->rememberReviewed();
        $this->recordAccountViewed();
    }

    public function getTitle(): string
    {
        return $this->event()->title;
    }

    public function getBreadcrumb(): string
    {
        return __('Review');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.payout-review')->viewData(fn () => $this->review()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [$this->rejectAction(), $this->payAction(), $this->cancelEventAction()];
    }

    /**
     * Record a transfer that finance has already sent. Pass the reviewed figures to
     * EventPayouts so a change during review can stop the payment record from being saved.
     */
    public function payAction(): Action
    {
        return Action::make('pay')
            ->label(__('Mark as paid'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn () => $this->canPay())
            ->modalHeading(fn () => __('Pay :amount', ['amount' => Money::format($this->breakdown()->payable(), app()->getLocale(), decimals: true)]))
            ->modalSubmitActionLabel(__('Yes, record payment'))
            ->steps([
                Step::make('payment')->label(__('Payment'))->schema([
                    Text::make(fn () => $this->account() === null
                        ? __('There is no payout account on file. Send the money as you agreed with the organizer, then record it here.')
                        : __('Send exactly this amount to :account first, then record it here. The organizer gets the transaction copy by email and on their Payouts page.', ['account' => $this->accountName()])),
                    ...$this->paymentFields(),
                ]),
                ConfirmStep::make(fn (Get $get) => [
                    __('Amount') => Money::format($this->breakdown()->payable(), app()->getLocale(), decimals: true),
                    __('Organizer') => $this->event()->organization->name,
                    __('Event') => $this->event()->title,
                    __('Sent to') => $this->accountName() ?? __('No payout account on file'),
                    __('Transaction reference') => $get('reference'),
                    __('Transaction copy') => Arr::first(Arr::wrap($get('proof')))?->getClientOriginalName(),
                    __('Remarks') => $get('remarks'),
                ], __('Only continue if the money has really been sent. This cannot be undone, and the organizer is told by email straight away.')),
            ])
            ->action(function (array $data, Action $action): void {
                $event = $this->event();

                try {
                    $payout = app(EventPayouts::class)->pay($event, auth()->user(), $this->reviewed, trim($data['reference']), $data['proof'], $data['remarks'] ?? null);
                } catch (PayoutException $exception) {
                    $this->refuse($exception, $action);
                }

                AuditTrail::record($event->organization, auth()->user(), 'admin.payout.paid', $event, [
                    'amount' => Money::format($payout->amount),
                    'reference' => $payout->reference,
                    'remarks' => $payout->remarks,
                    'requested_by_organizer' => $payout->requested_by !== null,
                ], byAdmin: true);

                $this->refreshReview();
                Notification::make()->title(__('Payment recorded.'))->body(__('The organizer is being told by email.'))->success()->send();
            });
    }

    /**
     * Confirms the organizer's request to cancel: the event is off, and the
     * ticket money just sent to the organizer is recorded.
     */
    public function cancelEventAction(): Action
    {
        return Action::make('cancelEvent')
            ->label(__('Confirm cancellation'))
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn () => (bool) $this->openRequest()?->is_cancellation)
            ->modalHeading(fn () => __('Cancel :event?', ['event' => $this->event()->title]))
            ->modalSubmitActionLabel(__('Yes, cancel the event'))
            ->steps(fn () => [
                Step::make('payment')->label($this->breakdown()->due() > 0 ? __('Payment') : __('Remarks'))->schema([
                    Text::make(fn () => $this->breakdown()->due() > 0
                        ? __('Send exactly :amount to :account first, then record it here. The organizer uses it to refund the buyers.', ['amount' => Money::format($this->breakdown()->due(), app()->getLocale(), decimals: true), 'account' => $this->accountName() ?? __('the account you agreed with the organizer')])
                        : __('There is no money to send for this event.')),
                    ...$this->paymentFields($this->breakdown()->due() > 0),
                ]),
                ConfirmStep::make(fn (Get $get) => [
                    __('Event') => $this->event()->title,
                    __('Organizer') => $this->event()->organization->name,
                    __('Reason buyers will see') => $this->openRequest()?->request_note,
                    __('Amount') => Money::format($this->breakdown()->due(), app()->getLocale(), decimals: true),
                    __('Sent to') => $this->breakdown()->due() > 0 ? ($this->accountName() ?? __('No payout account on file')) : null,
                    __('Transaction reference') => $get('reference'),
                    __('Transaction copy') => Arr::first(Arr::wrap($get('proof')))?->getClientOriginalName(),
                    __('Organizer refunds to buyers') => Money::format(app(EventPayouts::class)->owedToBuyers($this->event()), app()->getLocale(), decimals: true),
                    __('Remarks') => $get('remarks'),
                ], fn () => $this->breakdown()->due() > 0
                    ? __('Only continue if the money has really been sent. The event is cancelled for good: its tickets stop working, and the organizer and every buyer are told by email straight away.')
                    : __('The event is cancelled for good: its tickets stop working, and the organizer and every buyer are told by email straight away.')),
            ])
            ->action(function (array $data, Action $action): void {
                $event = $this->event();

                try {
                    $payout = app(EventPayouts::class)->confirmCancellation($event, auth()->user(), $this->reviewed, filled($data['reference'] ?? null) ? trim($data['reference']) : null, $data['proof'] ?? null, $data['remarks'] ?? null);
                } catch (PayoutException $exception) {
                    $this->refuse($exception, $action);
                }

                AuditTrail::record($event->organization, auth()->user(), 'admin.cancellation.confirmed', $event, [
                    'amount' => Money::format($payout->amount),
                    'reference' => $payout->reference,
                    'reason' => $payout->request_note,
                    'remarks' => $payout->remarks,
                ], byAdmin: true);

                $this->refreshReview();
                Notification::make()->title(__('Event cancelled.'))->body(__('The organizer and the buyers are being told by email.'))->success()->send();
            });
    }

    /**
     * Look up the open request again on submission because another reviewer may have
     * answered it while the dialog was open.
     */
    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('Reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->outlined()
            ->visible(fn () => $this->openRequest() !== null)
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalHeading(fn () => $this->openRequest()?->is_cancellation
                ? __('Reject the cancellation of :event?', ['event' => $this->event()->title])
                : __('Reject the request for :amount?', ['amount' => Money::format($this->openRequest()?->amount ?? 0, app()->getLocale())]))
            ->modalDescription(fn () => $this->openRequest()?->is_cancellation
                ? __('The event goes ahead and its tickets are on sale again. The organizer sees your remarks and can ask again.')
                : __('The organizer sees your remarks and can request the payout again. The money stays in their balance, so you can still pay it later.'))
            ->modalSubmitActionLabel(__('Yes, reject request'))
            ->schema([
                Textarea::make('remarks')->label(__('Why is it rejected?'))->rows(4)->required()->minLength(5)->maxLength(1000),
            ])
            ->action(function (array $data, Action $action): void {
                $event = $this->event();

                try {
                    $request = $this->openRequest() ?? throw new PayoutException(__('This request was already answered.'));
                    app(EventPayouts::class)->reject($request, auth()->user(), trim($data['remarks']));
                } catch (PayoutException $exception) {
                    $this->refuse($exception, $action);
                }

                AuditTrail::record($event->organization, auth()->user(), $request->is_cancellation ? 'admin.cancellation.rejected' : 'admin.payout.rejected', $event, [
                    ...($request->is_cancellation ? [] : ['amount' => Money::format($request->amount)]),
                    'remarks' => trim($data['remarks']),
                ], byAdmin: true);

                $this->refreshReview();
                Notification::make()->title(__('Request rejected.'))->body(__('The organizer is being told by email.'))->warning()->send();
            });
    }

    /**
     * The page shows the bank or wallet number in full: record who looked.
     */
    private function recordAccountViewed(): void
    {
        if (($account = $this->account()) !== null) {
            activity('payouts')->causedBy(auth()->user())->performedOn($account)->log('payout_account_viewed');
        }
    }

    /**
     * Show the open request separately from earlier decisions. For cancellations, include
     * the amount the organizer must return to buyers.
     *
     * @return array<string, mixed>
     */
    private function review(): array
    {
        $event = $this->event();
        $breakdown = $this->breakdown();
        $account = $this->account();
        $request = $this->openRequest();
        $isCancellation = (bool) $request?->is_cancellation;
        $isDue = $breakdown->net > 0 && ($event->isPayable() || $isCancellation);

        return [
            'event' => $event,
            'state' => app(EventPayouts::class)->state($event, $breakdown),
            'breakdown' => $breakdown,
            'showCalculation' => $isDue,
            'sections' => $isDue ? (new PayoutWorking)->sections($breakdown, forOrganizer: false) : [],
            'request' => $request,
            'isCancellation' => $isCancellation,
            'owedToBuyers' => $isCancellation || $event->status === EventStatus::Cancelled ? app(EventPayouts::class)->owedToBuyers($event) : 0,
            'account' => $account,
            'checks' => $isDue || $isCancellation ? app(PayoutChecks::class)->for($event, $breakdown, $account) : [],
            // The open request is shown at the top of the page.
            'history' => $event->payouts()->whereNotIn('id', $event->payouts()->open()->select('id'))->with(['account', 'requester', 'processor', 'media'])->latest('id')->get(),
            'organizationUrl' => OrganizationResource::canAccess() ? OrganizationResource::getUrl('view', ['record' => $event->organization]) : null,
        ];
    }

    /**
     * Require a transaction reference and proof only when money changes hands. A
     * cancellation with nothing due can still include remarks.
     *
     * @return list<Component>
     */
    private function paymentFields(bool $hasMoney = true): array
    {
        $payment = [
            TextInput::make('reference')
                ->label(__('Transaction reference'))
                ->helperText(__('The transaction ID from the bank, bKash or Nagad.'))
                ->required()
                ->maxLength(120),
            FileUpload::make('proof')
                ->label(__('Transaction copy'))
                ->helperText(__('PDF or photo, up to 10 MB.'))
                ->acceptedFileTypes(Payout::PROOF_TYPES)
                ->maxSize(10_240)
                ->storeFiles(false)
                ->required(),
        ];

        return [
            ...($hasMoney ? $payment : []),
            Textarea::make('remarks')
                ->label(__('Remarks for the organizer (optional)'))
                ->rows(3)
                ->maxLength(1000),
        ];
    }

    /**
     * Check both the event's earnings and the amount left after adjustments. An event can
     * earn money without leaving a balance to transfer.
     */
    private function canPay(): bool
    {
        $breakdown = $this->breakdown();

        return $this->event()->isPayable() && $breakdown->net > 0 && $breakdown->payable() > 0;
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->getRecord();
    }

    private function breakdown(): PayoutBreakdown
    {
        return app(PayoutCalculator::class)->forEvent($this->event());
    }

    private function account(): ?PayoutAccount
    {
        return app(EventPayouts::class)->accountFor($this->event());
    }

    private function accountName(): ?string
    {
        $account = $this->account();

        return $account === null ? null : "{$account->account_name} ({$account->fullLabel()})";
    }

    private function openRequest(): ?Payout
    {
        return $this->event()->payouts()->open()->latest('id')->first();
    }

    /**
     * Keep a fingerprint of the calculation and destination the reviewer saw. EventPayouts
     * compares it with the current details before recording a transfer.
     */
    private function rememberReviewed(): void
    {
        $this->reviewed = app(EventPayouts::class)->fingerprint($this->event(), $this->breakdown());
    }

    /**
     * Show why nothing was recorded, and the figures as they are now.
     */
    private function refuse(PayoutException $exception, Action $action): never
    {
        $this->refreshReview();
        Notification::make()->title($exception->getMessage())->danger()->persistent()->send();
        $action->cancel();
    }

    /**
     * Drop the cached payout relationships before taking a fresh fingerprint so the next
     * review includes the latest decision.
     */
    private function refreshReview(): void
    {
        $this->event()->refresh()->unsetRelation('latestPayout')->unsetRelation('payouts');
        $this->rememberReviewed();
    }
}
