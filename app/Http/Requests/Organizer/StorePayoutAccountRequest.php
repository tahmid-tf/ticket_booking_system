<?php

namespace App\Http\Requests\Organizer;

use App\Enums\PayoutAccountType;
use App\Rules\BangladeshPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validate the payout destination for the current organization. Bank transfers and mobile
 * wallets require different account details.
 */
class StorePayoutAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization !== null && $this->user()->can('managePayouts', $organization);
    }

    /**
     * Choose the required account details by destination. Bank transfers need routing and
     * branch information, while mobile wallets use a phone number.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isBank = $this->input('type') === PayoutAccountType::Bank->value;

        return [
            'type' => ['required', Rule::enum(PayoutAccountType::class)],
            'account_name' => ['required', 'string', 'max:160'],
            'bank_name' => [Rule::requiredIf($isBank), 'nullable', 'string', 'max:120'],
            'branch' => [Rule::requiredIf($isBank), 'nullable', 'string', 'max:120'],
            'account_number' => [Rule::requiredIf($isBank), 'nullable', 'regex:/^\d{8,20}$/'],
            'routing_number' => [Rule::requiredIf($isBank), 'nullable', 'digits:9'],
            'wallet_number' => [Rule::requiredIf(! $isBank), 'nullable', 'string', new BangladeshPhone],
        ];
    }
}
