<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Keep tax rates by effective date. The platform can pause VAT collection without
 * removing the saved rate history.
 */
#[Fillable(['code', 'name', 'rate_bps', 'effective_from', 'effective_to'])]
class TaxRule extends Model
{
    /** VAT on our own fees, one rate for the whole platform. */
    public const VAT = 'vat';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_bps' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    /**
     * The rule for a tax code in force on a given date.
     */
    public static function inForce(string $code, ?CarbonInterface $on = null): ?self
    {
        $date = ($on ?? self::today())->toDateString();

        return self::query()
            ->where('code', $code)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->latest('effective_from')
            ->first();
    }

    /**
     * Today where the platform operates: a rate starts at midnight there, not in UTC.
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('brand.display_timezone'))->startOfDay();
    }

    /**
     * The VAT to charge now, in basis points: nothing while an admin has VAT turned off.
     */
    public static function vatBps(): int
    {
        return PlatformSetting::vatEnabled() ? self::vatRateBps() : 0;
    }

    /**
     * The saved VAT rate in basis points on a given date, today by default, whether or not VAT is on.
     */
    public static function vatRateBps(?CarbonInterface $on = null): int
    {
        return self::inForce(self::VAT, $on)?->rate_bps ?? 0;
    }

    /**
     * Starts a new VAT rate on a date, replacing one that starts the same day.
     */
    public static function setVat(int $rateBps, CarbonInterface $startsOn): self
    {
        return self::updateOrCreate(
            ['code' => self::VAT, 'effective_from' => $startsOn->toDateString()],
            ['name' => 'VAT on platform service fees', 'rate_bps' => $rateBps, 'effective_to' => null],
        );
    }

    public function isScheduled(): bool
    {
        return $this->effective_from->toDateString() > self::today()->toDateString();
    }
}
