<?php

namespace App\Rules;

use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * The row exists and is either the current organization's own or shared
 * (organization_id is null). Used for venues.
 */
class BelongsToCurrentOrganizationOrShared implements ValidationRule
{
    public function __construct(private string $table) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var Organization|null $organization */
        $organization = request()->attributes->get('organization');

        $exists = DB::table($this->table)
            ->where('id', $value)
            ->whereNull('deleted_at')
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization?->id))
            ->exists();

        if (! $exists) {
            $fail(__('Choose one of your venues.'));
        }
    }
}
