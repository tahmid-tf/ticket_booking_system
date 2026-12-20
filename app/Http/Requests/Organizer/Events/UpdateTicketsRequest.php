<?php

namespace App\Http\Requests\Organizer\Events;

use App\Enums\DiscountType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Prices are paisa. Percent discounts are basis points (10% = 1000).
 */
class UpdateTicketsRequest extends FormRequest
{
    /**
     * Refuse before validating, so another organization's event never sees validation errors.
     */
    public function authorize(): bool
    {
        $event = $this->route('event');

        abort_if($event !== null && $event->organization_id !== $this->attributes->get('organization')?->id, 404);

        return true;
    }

    /**
     * Allow an empty ticket list while editing a draft. A new promo row can have a blank
     * code during autosave, but an existing code must keep a value.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ticket_types' => ['present', 'array', 'max:30'],
            'ticket_types.*.id' => ['nullable', 'integer'],
            'ticket_types.*.name' => ['required', 'string', 'max:60'],
            'ticket_types.*.description' => ['nullable', 'string', 'max:200'],
            'ticket_types.*.price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'ticket_types.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'ticket_types.*.min_per_order' => ['required', 'integer', 'min:1', 'max:50'],
            'ticket_types.*.max_per_order' => ['required', 'integer', 'min:1', 'max:50', 'gte:ticket_types.*.min_per_order'],
            'ticket_types.*.is_seated' => ['boolean'],
            'ticket_types.*.price_zone' => ['nullable', 'string', 'max:30'],

            'promo_codes' => ['sometimes', 'array', 'max:50'],
            'promo_codes.*.id' => ['nullable', 'integer'],
            'promo_codes.*.code' => ['nullable', 'required_with:promo_codes.*.id', 'string', 'alpha_dash:ascii', 'max:40', 'distinct:ignore_case'],
            'promo_codes.*.discount_type' => ['required', Rule::enum(DiscountType::class)],
            'promo_codes.*.discount_value' => ['required', 'integer', 'min:1'],
            'promo_codes.*.max_uses' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Apply the 10,000 basis point limit only to percentage discounts. Fixed discounts use
     * the same field to store paisa.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ($this->array('promo_codes') as $index => $code) {
                    if (($code['discount_type'] ?? null) === DiscountType::Percent->value && ($code['discount_value'] ?? 0) > 10000) {
                        $validator->errors()->add("promo_codes.{$index}.discount_value", __('A discount cannot be more than 100%.'));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ticket_types.*.name' => __('ticket name'),
            'ticket_types.*.price' => __('price'),
            'ticket_types.*.quantity' => __('quantity'),
            'promo_codes.*.code' => __('promo code'),
            'promo_codes.*.discount_value' => __('discount'),
            'promo_codes.*.max_uses' => __('max uses'),
        ];
    }
}
