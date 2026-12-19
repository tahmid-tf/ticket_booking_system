<?php

namespace App\Support\Payouts;

use App\Models\Event;
use App\Models\Organization;
use App\Models\Payout;
use App\Models\Settlement;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Localizable;

/**
 * Figures for a payout statement and the VAT invoice for the platform's
 * services in it. The service fee is the commission on the orders settled,
 * whether the buyer or the organizer paid it.
 */
class SettlementStatement
{
    use Localizable;

    /**
     * The statement of a payout that was made.
     */
    public function download(Settlement $settlement): Response
    {
        $settlement->loadMissing(['organization', 'event', 'payouts.account']);
        $statement = self::for($settlement);

        return $this->pdf($statement['number'], $settlement->organization, $settlement->event, $statement['breakdown'], $settlement->created_at, $statement, $settlement->payouts);
    }

    /**
     * How a payout not made yet is worked out, as of now.
     */
    public function downloadCalculation(Event $event): Response
    {
        $breakdown = app(PayoutCalculator::class)->forEvent($event);
        abort_if($breakdown->lastEntryId === 0, 404);

        return $this->pdf('payout-calculation-'.$event->slug, $event->organization, $event, $breakdown, now());
    }

    /**
     * In English: the PDF font has no Bangla glyphs, nor the taka sign.
     *
     * @param  array<string, mixed>|null  $statement  null before payment
     * @param  Collection<int, Payout>|null  $payouts
     */
    private function pdf(string $name, Organization $organization, ?Event $event, PayoutBreakdown $breakdown, CarbonInterface $issuedAt, ?array $statement = null, ?Collection $payouts = null): Response
    {
        $money = fn (int $paisa) => 'BDT '.Money::format($paisa, decimals: true, symbol: false);

        $pdf = $this->withLocale('en', fn () => Pdf::loadView('invoices.settlement', [
            'title' => $statement === null ? __('Payout calculation') : __('Payout statement'),
            'organization' => $organization,
            'event' => $event,
            'breakdown' => $breakdown,
            'sections' => (new PayoutWorking($money))->sections($breakdown, forOrganizer: true),
            'issuedAt' => $issuedAt,
            'statement' => $statement,
            'payouts' => $payouts,
            'money' => $money,
        ])->output());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
        ]);
    }

    /**
     * @return array{breakdown: PayoutBreakdown, service_fee: int, addons: int, vat: int, invoice_total: int, number: string}
     */
    public static function for(Settlement $settlement): array
    {
        $breakdown = app(PayoutCalculator::class)->forSettlement($settlement);

        return [
            'breakdown' => $breakdown,
            'service_fee' => $breakdown->serviceCharge,
            'addons' => $settlement->addons,
            'vat' => $settlement->vat,
            'invoice_total' => $breakdown->serviceCharge + $settlement->addons + $settlement->vat,
            'number' => 'ST-'.$settlement->created_at->format('Y').'-'.str_pad((string) $settlement->id, 6, '0', STR_PAD_LEFT),
        ];
    }
}
