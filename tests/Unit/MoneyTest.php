<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function formatCases(): array
    {
        return [
            'zero' => [0, '৳0'],
            'under a thousand' => [99900, '৳999'],
            'thousands' => [125000, '৳1,250'],
            'lakh' => [12500000, '৳1,25,000'],
            'crore' => [1250000000, '৳1,25,00,000'],
            'paisa shown when non-zero' => [125050, '৳1,250.50'],
            'single paisa digit padded' => [125005, '৳1,250.05'],
            'negative' => [-12500000, '-৳1,25,000'],
        ];
    }

    #[DataProvider('formatCases')]
    public function test_it_formats_with_lakh_grouping(int $paisa, string $expected): void
    {
        $this->assertSame($expected, Money::format($paisa));
    }

    public function test_it_formats_bangla_digits(): void
    {
        $this->assertSame('৳১,২৫,০০০', Money::format(12500000, 'bn'));
    }

    public function test_decimals_and_symbol_can_be_forced(): void
    {
        $this->assertSame('1,250.00', Money::format(125000, decimals: true, symbol: false));
    }

    public function test_it_converts_taka_to_paisa(): void
    {
        $this->assertSame(125050, Money::fromTaka('1250.50'));
        $this->assertSame(125050, Money::fromTaka('1250.5'));
        $this->assertSame(125000, Money::fromTaka(1250));
        $this->assertSame(-500, Money::fromTaka('-5'));
    }

    public function test_it_rejects_invalid_taka(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromTaka('12.345');
    }
}
