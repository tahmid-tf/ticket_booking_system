<?php

namespace App\Http\Requests\Organizer;

use App\Models\Organization;
use App\Rules\BangladeshPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Check the user's permission to edit the current organization before validating its
 * profile details.
 */
class StoreOrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return $organization !== null && $this->user()->can('update', $organization);
    }

    /**
     * Allow the organization to keep its current public address while preventing it from
     * taking another organizer's slug.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = $this->user()->resolveCurrentOrganization();

        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'alpha_dash:ascii', 'lowercase', Rule::unique(Organization::class)->ignore($organization->id)],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', new BangladeshPhone],
            'website' => ['nullable', 'url', 'max:255'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=128,min_height=128'],
        ];
    }
}
