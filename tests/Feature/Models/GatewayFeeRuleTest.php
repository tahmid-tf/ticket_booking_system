<?php

namespace Tests\Feature\Models;

use App\Models\GatewayFeeRule;
use Tests\TestCase;

class GatewayFeeRuleTest extends TestCase
{
    public function test_fee_is_percentage_rounded_half_up_plus_fixed(): void
    {
        $rule = new GatewayFeeRule(['percent_bps' => 150, 'fixed' => 0]);
        $withFixed = new GatewayFeeRule(['percent_bps' => 290, 'fixed' => 3000]);

        $this->assertSame(1_500, $rule->feeFor(100_000));
        $this->assertSame(2, $rule->feeFor(100)); // 1.5 paisa rounds up
        $this->assertSame(1, $rule->feeFor(99)); // 1.485 paisa rounds down
        $this->assertSame(5_900, $withFixed->feeFor(100_000));
    }
}
