<?php

namespace App\Http\Requests\Organizer;

use App\Models\User;
use App\Rules\BangladeshPhone;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Validate an organization-managed login. The email is the sign-in name and the phone
 * number is optional.
 */
class StoreManagerAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageTeam', $this->attributes->get('organization'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => mb_strtolower(trim((string) $this->input('email'))),
            'phone' => filled($this->input('phone')) ? $this->input('phone') : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', new BangladeshPhone],
            'password' => ['required', 'string', Password::default()],
        ];
    }

    /**
     * Include deleted accounts in the phone lookup so restoring a staff login cannot give
     * two accounts the same number.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->phone() !== null && User::withTrashed()->where('phone', $this->phone())->exists()) {
                    $validator->errors()->add('phone', __('This mobile number already has an account.'));
                }
            },
        ];
    }

    public function phone(): ?string
    {
        return $this->input('phone') === null ? null : PhoneNumber::normalize($this->input('phone'));
    }
}
