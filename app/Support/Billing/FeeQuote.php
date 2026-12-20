<?php

namespace App\Support\Billing;

use App\Enums\FeeMode;
use App\Models\Plan;

/**
 * Everything the fee calculator needs to price one event.
 */
final readonly class FeeQuote
{
    /**
     * @param  list<TicketLine>  $tickets
     * @param  array<string, int>  $paymentMix  gateway method => share (any scale)
     * @param  array<string, int>  $addons  addon slug => quantity
     * @param  int|null  $expectedAttendees  defaults to the total ticket quantity
     */
    public function __construct(
        public Plan $plan,
        public array $tickets,
        public FeeMode $feeMode = FeeMode::PassOn,
        public array $paymentMix = [],
        public array $addons = [],
        public ?int $expectedAttendees = null,
    ) {}

    /**
     * Use the expected audience when pricing part of an event. Otherwise, use the combined
     * quantity of the quoted ticket types.
     */
    public function attendees(): int
    {
        return $this->expectedAttendees ?? array_sum(array_map(fn (TicketLine $ticket) => $ticket->quantity, $this->tickets));
    }

    public function withPlan(Plan $plan): self
    {
        return new self($plan, $this->tickets, $this->feeMode, $this->paymentMix, $this->addons, $this->expectedAttendees);
    }
}
