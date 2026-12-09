<?php

namespace App\Support\Billing;

use App\Enums\FeeMode;

/**
 * The full result of pricing an event. Snapshotted onto orders so later
 * rule changes never alter past sales. Amounts in paisa, rates in bps.
 */
final readonly class FeeBreakdown
{
    /**
     * @param  list<TicketFees>  $lines
     * @param  list<array{slug: string, name: string, quantity: int, total: int}>  $addonLines
     */
    public function __construct(
        public string $planSlug,
        public FeeMode $feeMode,
        public int $attendees,
        public int $rateBps,
        public int $perTicketFixed,
        public ?int $perTicketCap,
        public int $vatBps,
        public array $lines,
        public array $addonLines,
        public int $gross,
        public int $commission,
        public int $gatewayFee,
        public int $addons,
        public int $vat,
        public int $buyerTotal,
        public int $payout,
    ) {}

    /**
     * Share of face value the organizer does not keep, in bps.
     */
    public function effectiveBps(): int
    {
        if ($this->gross === 0) {
            return 0;
        }

        return intdiv(($this->gross - $this->payout) * 10000 + intdiv($this->gross, 2), $this->gross);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'plan' => $this->planSlug,
            'fee_mode' => $this->feeMode->value,
            'attendees' => $this->attendees,
            'rate_bps' => $this->rateBps,
            'per_ticket_fixed' => $this->perTicketFixed,
            'per_ticket_cap' => $this->perTicketCap,
            'vat_bps' => $this->vatBps,
            'lines' => array_map(fn (TicketFees $line) => $line->toArray(), $this->lines),
            'addon_lines' => $this->addonLines,
            'gross' => $this->gross,
            'commission' => $this->commission,
            'gateway_fee' => $this->gatewayFee,
            'addons' => $this->addons,
            'vat' => $this->vat,
            'buyer_total' => $this->buyerTotal,
            'payout' => $this->payout,
            'effective_bps' => $this->effectiveBps(),
        ];
    }
}
