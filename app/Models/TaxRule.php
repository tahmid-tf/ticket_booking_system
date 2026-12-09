<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'rate_bps', 'effective_from', 'effective_to'])]
class TaxRule extends Model
{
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
        $date = ($on ?? now())->toDateString();

        return self::query()
            ->where('code', $code)
            ->whereDate('effective_from', '<=', $date)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))
            ->latest('effective_from')
            ->first();
    }
}
