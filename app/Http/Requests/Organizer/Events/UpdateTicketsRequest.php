<?php

namespace App\Http\Requests\Organizer\Events;

use App\Enums\DiscountType;
use App\Enums\QuestionType;
use App\Enums\TransferPolicy;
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'seat_map_id' => ['nullable', 'integer'],
            'sales_start_at' => ['nullable', 'date'],
            'sales_end_at' => ['nullable', 'date', 'after:sales_start_at'],
            'requires_attendee_names' => ['boolean'],
            'requires_phone_otp' => ['boolean'],
            'max_per_buyer' => ['nullable', 'integer', 'min:1', 'max:100'],
            'waiting_room' => ['boolean'],
            'waiting_room_rate' => ['required_if_accepted:waiting_room', 'nullable', 'integer', 'min:10', 'max:10000'],
            'requires_id_check' => ['boolean'],
            'transfer_policy' => ['nullable', Rule::enum(TransferPolicy::class)],
            'rotating_qr' => ['boolean'],

            'ticket_types' => ['present', 'array', 'max:30'],
            'ticket_types.*.id' => ['nullable', 'integer'],
            'ticket_types.*.name' => ['required', 'string', 'max:60'],
            'ticket_types.*.description' => ['nullable', 'string', 'max:200'],
            'ticket_types.*.price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'ticket_types.*.quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'ticket_types.*.min_per_order' => ['required', 'integer', 'min:1', 'max:50'],
            'ticket_types.*.max_per_order' => ['required', 'integer', 'min:1', 'max:50', 'gte:ticket_types.*.min_per_order'],
            'ticket_types.*.sales_start_at' => ['nullable', 'date'],
            'ticket_types.*.sales_end_at' => ['nullable', 'date', 'after:ticket_types.*.sales_start_at'],
            'ticket_types.*.is_seated' => ['boolean'],
            'ticket_types.*.price_zone' => ['nullable', 'string', 'max:30'],
            'ticket_types.*.is_hidden' => ['boolean'],

            'promo_codes' => ['present', 'array', 'max:50'],
            'promo_codes.*.id' => ['nullable', 'integer'],
            'promo_codes.*.code' => ['required', 'string', 'alpha_dash', 'max:40', 'distinct:ignore_case'],
            'promo_codes.*.discount_type' => ['required', Rule::enum(DiscountType::class)],
            'promo_codes.*.discount_value' => ['required', 'integer', 'min:1'],
            'promo_codes.*.max_uses' => ['nullable', 'integer', 'min:1'],
            'promo_codes.*.ends_at' => ['nullable', 'date'],
            'promo_codes.*.is_active' => ['boolean'],

            'questions' => ['present', 'array', 'max:20'],
            'questions.*.id' => ['nullable', 'integer'],
            'questions.*.label' => ['required', 'string', 'max:120'],
            'questions.*.type' => ['required', Rule::enum(QuestionType::class)],
            'questions.*.options' => ['nullable', 'array', 'max:20', 'required_if:questions.*.type,select'],
            'questions.*.options.*' => ['string', 'max:80'],
            'questions.*.is_required' => ['boolean'],
            'questions.*.per_attendee' => ['boolean'],
        ];
    }

    /**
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
            'questions.*.label' => __('question'),
        ];
    }
}
