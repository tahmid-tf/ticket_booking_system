<?php

namespace App\Http\Requests;

use App\Enums\FeeMode;
use App\Models\Addon;
use App\Models\GatewayFeeRule;
use App\Models\Plan;
use App\Support\Billing\FeeQuote;
use App\Support\Billing\TicketLine;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Build a fee quote from the public calculator. Reject inactive plans and unknown add-ons
 * or payment methods before calculating prices.
 */
class CalculateFeesRequest extends FormRequest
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
            'plan' => ['required', 'string', Rule::exists('plans', 'slug')->where('is_active', true)->where('is_public', true)],
            'fee_mode' => ['required', Rule::enum(FeeMode::class)],
            'tickets' => ['required', 'array', 'min:1', 'max:20'],
            'tickets.*.name' => ['nullable', 'string', 'max:80'],
            'tickets.*.price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'tickets.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'expected_attendees' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'addons' => ['array'],
            'addons.*' => ['integer', 'min:0', 'max:1000000'],
            'payment_mix' => ['array'],
            'payment_mix.*' => ['integer', 'min:0', 'max:100'],
        ];
    }

    /**
     * Check the submitted add-on and payment method keys against active pricing rules. A
     * custom payment mix needs at least one method with a positive share.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $unknownAddons = array_diff(array_keys($this->array('addons')), Addon::active()->pluck('slug')->all());
                $unknownMethods = array_diff(array_keys($this->array('payment_mix')), GatewayFeeRule::where('is_active', true)->pluck('method')->all());

                if ($unknownAddons !== []) {
                    $validator->errors()->add('addons', __('Unknown add-on: :name.', ['name' => implode(', ', $unknownAddons)]));
                }

                if ($unknownMethods !== []) {
                    $validator->errors()->add('payment_mix', __('Unknown payment method: :name.', ['name' => implode(', ', $unknownMethods)]));
                }

                if ($this->array('payment_mix') !== [] && array_sum($this->array('payment_mix')) === 0) {
                    $validator->errors()->add('payment_mix', __('Give at least one payment method a share.'));
                }
            },
        ];
    }

    /**
     * Build the calculator input from validated form values. Leave expected attendance
     * unset when the calculator should count the tickets instead.
     */
    public function toQuote(): FeeQuote
    {
        $plan = Plan::with('commissionTiers')->where('slug', $this->string('plan'))->firstOrFail();

        return new FeeQuote(
            plan: $plan,
            tickets: array_map(
                fn (array $ticket) => new TicketLine((string) ($ticket['name'] ?? ''), (int) $ticket['price'], (int) $ticket['quantity']),
                array_values($this->array('tickets')),
            ),
            feeMode: $this->enum('fee_mode', FeeMode::class),
            paymentMix: array_map('intval', $this->array('payment_mix')),
            addons: array_map('intval', $this->array('addons')),
            expectedAttendees: $this->integer('expected_attendees') ?: null,
        );
    }
}
