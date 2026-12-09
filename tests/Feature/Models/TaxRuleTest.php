<?php

namespace Tests\Feature\Models;

use App\Models\TaxRule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_in_force_returns_the_rate_effective_on_the_given_date(): void
    {
        TaxRule::create(['code' => 'vat', 'name' => 'VAT', 'rate_bps' => 1000, 'effective_from' => '2020-01-01', 'effective_to' => '2025-06-30']);
        TaxRule::create(['code' => 'vat', 'name' => 'VAT', 'rate_bps' => 1500, 'effective_from' => '2025-07-01']);

        $this->assertSame(1000, TaxRule::inForce('vat', CarbonImmutable::parse('2025-06-30'))?->rate_bps);
        $this->assertSame(1500, TaxRule::inForce('vat', CarbonImmutable::parse('2025-07-01'))?->rate_bps);
        $this->assertNull(TaxRule::inForce('vat', CarbonImmutable::parse('2019-12-31')));
    }
}
