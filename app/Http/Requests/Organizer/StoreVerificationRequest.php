<?php

namespace App\Http\Requests\Organizer;

use App\Http\Requests\Concerns\ValidatesKycDetails;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreVerificationRequest extends FormRequest
{
    use ValidatesKycDetails;

    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization !== null && $this->user()->can('update', $organization);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->kycRules($this->user()->resolveCurrentOrganization());
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->kycAttributes();
    }
}
