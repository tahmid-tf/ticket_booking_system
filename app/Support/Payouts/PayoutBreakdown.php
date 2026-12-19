<?php

namespace App\Support\Payouts;

/**
 * How one event's payout is worked out, line by line. All amounts in paisa.
 *
 * What buyers paid, less the service charge and gateway fee they paid on top,
 * is the ticket sales. Ticket sales, less everything the organizer bears, is
 * the event's net. The net plus any balance carried over is the payout.
 */
final readonly class PayoutBreakdown
{
    /**
     * @param  list<array{name: string, quantity: int, unit_price: int, discount: int, total: int}>  $lines  paid tickets, by type and price
     * @param  list<array{absorbed: bool, quantity: int, price: int, service: int, rounding: int, gateway: int, gateway_bps: int|null}>  $feeLines  fees per ticket, as frozen on each order
     * @param  list<array{bps: int, base: int, exact: int, amount: int}>  $vatLines  VAT on the orders' service charge, by rate
     */
    public function __construct(
        public int $orders,
        public int $tickets,
        public array $lines,
        /** Everything buyers paid, fees included. */
        public int $collected,
        /** Service charge on those orders, whoever bore it. */
        public int $serviceCharge,
        /** Gateway fee on those orders, whoever bore it. */
        public int $gatewayFee,
        /** Ticket prices before promo codes. */
        public int $faceValue,
        public int $discounts,
        /** Ticket sales booked for the organizer (face value less discounts). */
        public int $sales,
        /** Service charge taken from the organizer instead of the buyer. */
        public int $absorbedServiceCharge,
        /** Gateway fee taken from the organizer instead of the buyer. */
        public int $absorbedGatewayFee,
        public int $vat,
        public int $addons,
        public int $refunds,
        /** Corrections finance booked on this event (positive or negative). */
        public int $adjustments,
        public int $net,
        /** Balance left from outside this event: adjustments and late refunds (positive or negative). */
        public int $carriedOver,
        /** The newest ledger entry included; 0 when there is none. */
        public int $lastEntryId,
        public array $feeLines = [],
        public array $vatLines = [],
    ) {}

    public function payable(): int
    {
        return $this->net + $this->carriedOver;
    }

    /**
     * What to send for this event now; nothing when it earned nothing itself.
     */
    public function due(): int
    {
        return $this->net > 0 ? max(0, $this->payable()) : 0;
    }

    /**
     * Whether the lines above really add up to the net booked on the ledger.
     */
    public function addsUp(): bool
    {
        return $this->sales === $this->faceValue - $this->discounts
            && $this->collected === $this->sales + ($this->serviceCharge - $this->absorbedServiceCharge) + ($this->gatewayFee - $this->absorbedGatewayFee)
            && $this->net === $this->sales - $this->absorbedServiceCharge - $this->absorbedGatewayFee - $this->vat - $this->addons - $this->refunds + $this->adjustments;
    }

    /**
     * Changes whenever the amount, or anything it was worked out from, does.
     */
    public function fingerprint(): string
    {
        return "{$this->payable()}:{$this->lastEntryId}";
    }
}
