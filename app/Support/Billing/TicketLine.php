<?php

namespace App\Support\Billing;

/**
 * One ticket type in a fee quote. Price in paisa.
 */
final readonly class TicketLine
{
    public function __construct(
        public string $name,
        public int $price,
        public int $quantity,
    ) {}

    public function isFree(): bool
    {
        return $this->price === 0;
    }
}
