<?php

namespace App\Http\Requests\Organizer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization !== null && $this->user()->can('update', $organization);
    }

    /**
     * Documents already on file need not be uploaded again.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->user()->resolveCurrentOrganization();
        $document = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

        return [
            'legal_name' => ['required', 'string', 'max:160'],
            'trade_licence' => ['required', 'string', 'max:60'],
            'tin' => ['required', 'digits:12'],
            'bin' => ['nullable', 'string', 'regex:/^\d{9}(-\d{4})?$|^\d{13}$/'],
            'trade_licence_file' => [$organization?->hasMedia('kyc_trade_licence') ? 'nullable' : 'required', ...$document],
            'owner_nid_file' => [$organization?->hasMedia('kyc_owner_nid') ? 'nullable' : 'required', ...$document],
            'tin_certificate_file' => ['nullable', ...$document],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tin' => 'TIN',
            'bin' => 'BIN',
            'trade_licence_file' => __('trade licence document'),
            'owner_nid_file' => __('owner NID'),
            'tin_certificate_file' => __('TIN certificate'),
        ];
    }
}
