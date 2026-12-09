<?php

namespace App\Support\Billing;

use App\Models\SubscriptionInvoice;
use Carbon\CarbonInterface;

/**
 * What happened when an organizer picked a plan.
 */
final readonly class PlanChange
{
    public const ACTIVATED = 'activated';

    public const SCHEDULED = 'scheduled';

    public const AWAITING_PAYMENT = 'awaiting_payment';

    public function __construct(
        public string $outcome,
        public ?SubscriptionInvoice $invoice = null,
        public ?CarbonInterface $effectiveAt = null,
    ) {}

    public function needsPayment(): bool
    {
        return $this->outcome === self::AWAITING_PAYMENT;
    }
}
