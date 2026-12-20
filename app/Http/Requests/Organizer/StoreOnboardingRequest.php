<?php

namespace App\Http\Requests\Organizer;

use App\Http\Requests\Concerns\ValidatesKycDetails;
use App\Rules\BangladeshPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Organization setup for someone who already has an account: everything in one form.
 */
class StoreOnboardingRequest extends FormRequest
{
    use ValidatesKycDetails;

    /**
     * Allow a first-time organizer to start setup. Resuming setup for an existing
     * organization requires permission to edit its details.
     */
    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization === null || $this->user()->can('update', $organization);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', new BangladeshPhone],
            ...$this->kycRules($this->user()->resolveCurrentOrganization()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->kycAttributes();
    }
}
