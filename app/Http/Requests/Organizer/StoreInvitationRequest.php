<?php

namespace App\Http\Requests\Organizer;

use App\Enums\OrganizationRole;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageTeam', $this->attributes->get('organization'));
    }

    /**
     * "contact" is an email address or a Bangladeshi mobile number.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'contact' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->filled('contact') && $this->contactEmail() === null && $this->contactPhone() === null) {
                    $validator->errors()->add('contact', __('Enter an email address or a Bangladeshi mobile number.'));
                }
            },
        ];
    }

    public function contactEmail(): ?string
    {
        $contact = trim((string) $this->input('contact'));

        return filter_var($contact, FILTER_VALIDATE_EMAIL) ? mb_strtolower($contact) : null;
    }

    public function contactPhone(): ?string
    {
        return $this->contactEmail() === null ? PhoneNumber::normalize($this->input('contact')) : null;
    }
}
