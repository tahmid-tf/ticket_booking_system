<?php

namespace App\Http\Requests\Organizer\Events;

use App\Enums\FeeMode;
use App\Models\Addon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateFeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'fee_mode' => ['required', Rule::enum(FeeMode::class)],
            'uses_pay_per_event' => ['boolean'],
            'addons' => ['array'],
            'addons.*' => ['integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $unknown = array_diff(array_keys($this->array('addons')), Addon::active()->pluck('slug')->all());

                if ($unknown !== []) {
                    $validator->errors()->add('addons', __('Unknown add-on: :name.', ['name' => implode(', ', $unknown)]));
                }
            },
        ];
    }
}
