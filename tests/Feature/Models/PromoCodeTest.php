<?php

namespace Tests\Feature\Models;

use App\Enums\DiscountType;
use App\Models\PromoCode;
use Tests\TestCase;

class PromoCodeTest extends TestCase
{
    public function test_percent_discount_is_rounded_to_the_nearest_paisa(): void
    {
        $code = new PromoCode(['discount_type' => DiscountType::Percent, 'discount_value' => 1250]);

        $this->assertSame(12_500, $code->discountFor(100_000));
        $this->assertSame(125, $code->discountFor(999));
    }

    public function test_fixed_discount_never_exceeds_the_ticket_price(): void
    {
        $code = new PromoCode(['discount_type' => DiscountType::Fixed, 'discount_value' => 50_000]);

        $this->assertSame(50_000, $code->discountFor(80_000));
        $this->assertSame(30_000, $code->discountFor(30_000));
    }

    public function test_code_is_unusable_when_inactive_used_up_or_outside_its_window(): void
    {
        $this->travelTo('2026-12-09 12:00:00');

        $usable = new PromoCode(['is_active' => true, 'max_uses' => 10, 'uses' => 9]);
        $inactive = new PromoCode(['is_active' => false]);
        $usedUp = new PromoCode(['is_active' => true, 'max_uses' => 10, 'uses' => 10]);
        $notStarted = new PromoCode(['is_active' => true, 'starts_at' => '2026-12-10 00:00:00']);
        $expired = new PromoCode(['is_active' => true, 'ends_at' => '2026-12-09 11:00:00']);

        $this->assertTrue($usable->isUsable());
        $this->assertFalse($inactive->isUsable());
        $this->assertFalse($usedUp->isUsable());
        $this->assertFalse($notStarted->isUsable());
        $this->assertFalse($expired->isUsable());
    }
}
