<?php

namespace App\Rules;

use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Use the same Bangladesh mobile number rules for form validation and account lookup.
 */
class BangladeshPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PhoneNumber::isValid($value)) {
            $fail(__('Enter a valid Bangladeshi mobile number, e.g. 01712 345678.'));
        }
    }
}
