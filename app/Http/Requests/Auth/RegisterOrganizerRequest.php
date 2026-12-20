<?php

namespace App\Http\Requests\Auth;

use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Requests\Concerns\ValidatesKycDetails;
use App\Models\User;
use App\Rules\BangladeshPhone;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validate the new account and organization documents together. Normalize the phone
 * number and email before checking the submitted details.
 */
class RegisterOrganizerRequest extends FormRequest
{
    use PasswordValidationRules, ValidatesKycDetails;

    /**
     * Normalize contact details before checking uniqueness so alternate spellings of a
     * phone number or email match existing accounts.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => PhoneNumber::normalize($this->string('phone')) ?? $this->input('phone'),
            'email' => $this->string('email')->trim()->lower()->value(),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', new BangladeshPhone, Rule::unique(User::class)],
            'organization_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->optionalPasswordRules(),
            ...$this->kycRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.unique' => __('This number already has an account. Sign in instead.'),
            'email.unique' => __('This email already has an account. Sign in instead.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['organization_name' => __('organizer name'), ...$this->kycAttributes()];
    }
}
