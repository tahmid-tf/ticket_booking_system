<?php

namespace App\Filament\Resources\Payouts\Pages;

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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/**
 * One event's payout under review: who gets the money, how the amount is
 * worked out, what to check, and everything that happened before.
 */
class ViewPayout extends ViewRecord
{
    protected static string $resource = PayoutResource::class;

    /** Whether the full account number is on screen. */
    #[Locked]
    public bool $showAccount = false;

    /** The figures as they were when the admin opened the page; paying checks they still hold. */
    #[Locked]
    public string $reviewed = '';

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->rememberReviewed();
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
        return [$this->rejectAction(), $this->payAction()];
    }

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
                    Textarea::make('remarks')
                        ->label(__('Remarks for the organizer (optional)'))
                        ->rows(3)
                        ->maxLength(1000),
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

    public function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('Reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->outlined()
            ->visible(fn () => $this->openRequest() !== null)
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalHeading(fn () => __('Reject the request for :amount?', ['amount' => Money::format($this->openRequest()?->amount ?? 0, app()->getLocale())]))
            ->modalDescription(__('The organizer sees your remarks and can request the payout again. The money stays in their balance, so you can still pay it later.'))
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

                AuditTrail::record($event->organization, auth()->user(), 'admin.payout.rejected', $event, [
                    'amount' => Money::format($request->amount),
                    'remarks' => trim($data['remarks']),
                ], byAdmin: true);

                $this->refreshReview();
                Notification::make()->title(__('Request rejected.'))->body(__('The organizer is being told by email.'))->warning()->send();
            });
    }

    /**
     * Bank and wallet numbers are sensitive: record who looked.
     */
    public function revealAccount(): void
    {
        abort_unless(PayoutResource::canAccess(), 403);

        if (($account = $this->account()) !== null) {
            activity('payouts')->causedBy(auth()->user())->performedOn($account)->log('payout_account_viewed');
            $this->showAccount = true;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function review(): array
    {
        $event = $this->event();
        $breakdown = $this->breakdown();
        $account = $this->account();
        $isDue = $breakdown->net > 0 && $event->isPayable();

        return [
            'event' => $event,
            'state' => app(EventPayouts::class)->state($event, $breakdown),
            'breakdown' => $breakdown,
            'showCalculation' => $isDue,
            'sections' => $isDue ? (new PayoutWorking)->sections($breakdown, forOrganizer: false) : [],
            'request' => $this->openRequest(),
            'account' => $account,
            'showAccount' => $this->showAccount,
            'checks' => $isDue ? app(PayoutChecks::class)->for($event, $breakdown, $account) : [],
            // The open request is shown at the top of the page.
            'history' => $event->payouts()->whereNotIn('id', $event->payouts()->open()->select('id'))->with(['account', 'requester', 'processor', 'media'])->latest('id')->get(),
            'organizationUrl' => OrganizationResource::canAccess() ? OrganizationResource::getUrl('view', ['record' => $event->organization]) : null,
        ];
    }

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

        return $account === null ? null : "{$account->account_name} ({$account->display_hint})";
    }

    private function openRequest(): ?Payout
    {
        return $this->event()->payouts()->open()->latest('id')->first();
    }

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

    private function refreshReview(): void
    {
        $this->event()->refresh()->unsetRelation('latestPayout')->unsetRelation('payouts');
        $this->rememberReviewed();
        $this->showAccount = false;
    }
}
