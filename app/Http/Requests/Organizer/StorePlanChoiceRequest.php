<?php

namespace App\Http\Requests\Organizer;

use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanChoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization !== null && $this->user()->can('managePayouts', $organization);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', Rule::exists(Plan::class, 'slug')->where('is_public', true)->where('is_active', true)->whereNull('per_event_price')],
        ];
    }
}
