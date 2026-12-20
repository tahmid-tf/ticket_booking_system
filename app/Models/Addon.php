<?php

namespace App\Models;

use App\Enums\AddonPricing;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Price an optional service for an event. A per-event charge applies once for any
 * positive quantity, while a per-unit charge scales with quantity.
 */
#[Fillable(['slug', 'name', 'description', 'pricing', 'price', 'unit_label', 'is_active', 'sort_order'])]
class Addon extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pricing' => AddonPricing::class,
            'price' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function totalFor(int $quantity): int
    {
        return $this->pricing === AddonPricing::PerUnit ? $this->price * $quantity : ($quantity > 0 ? $this->price : 0);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order');
    }
}
