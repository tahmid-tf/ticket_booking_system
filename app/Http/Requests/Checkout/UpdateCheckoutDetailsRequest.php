<?php

namespace App\Http\Requests\Checkout;

use App\Enums\QuestionType;
use App\Models\EventQuestion;
use App\Models\Order;
use App\Rules\BangladeshPhone;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Buyer contact details, attendee names (when the event asks for them) and
 * answers to the organizer's checkout questions.
 */
class UpdateCheckoutDetailsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->order();
        $ticketCount = (int) $order->items()->sum('quantity');

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', new BangladeshPhone],
            'attendees' => ['array', 'max:'.$ticketCount],
            'attendees.*' => [$order->event->requires_attendee_names ? 'required' : 'nullable', 'string', 'max:120'],
            'answers' => ['array'],
        ];

        if ($order->event->requires_attendee_names) {
            $rules['attendees'][] = 'size:'.$ticketCount;
            $rules['attendees'][] = 'required';
        }

        foreach ($this->questions() as $question) {
            $keys = $question->per_attendee
                ? array_map(fn (int $position) => "answers.attendees.{$position}.{$question->id}", range(0, max(0, $ticketCount - 1)))
                : ["answers.order.{$question->id}"];

            foreach ($keys as $key) {
                $rules[$key] = $this->answerRules($question);
            }
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['attendees.*' => __('attendee name')];

        foreach ($this->questions() as $question) {
            $attributes[$question->per_attendee ? "answers.attendees.*.{$question->id}" : "answers.order.{$question->id}"] = $question->label;
        }

        return $attributes;
    }

    /**
     * @return array{name: string, email: string, phone: string, attendees: list<string|null>, answers: array<string, mixed>}
     */
    public function details(): array
    {
        $questionIds = $this->questions()->pluck('id')->all();
        $answers = (array) $this->validated('answers', []);

        return [
            'name' => trim($this->validated('name')),
            'email' => mb_strtolower(trim($this->validated('email'))),
            'phone' => PhoneNumber::normalize($this->validated('phone')),
            'attendees' => array_values(array_map(fn ($name) => $name === null ? null : trim($name), (array) $this->validated('attendees', []))),
            'answers' => [
                'order' => array_intersect_key((array) ($answers['order'] ?? []), array_flip($questionIds)),
                'attendees' => array_map(fn ($set) => array_intersect_key((array) $set, array_flip($questionIds)), (array) ($answers['attendees'] ?? [])),
            ],
        ];
    }

    private function order(): Order
    {
        return $this->route('order');
    }

    /**
     * @return Collection<int, EventQuestion>
     */
    private function questions(): Collection
    {
        return $this->order()->event->questions()->orderBy('sort_order')->get();
    }

    /**
     * @return list<mixed>
     */
    private function answerRules(EventQuestion $question): array
    {
        $required = $question->is_required ? ($question->type === QuestionType::Checkbox ? 'accepted' : 'required') : 'nullable';

        return match ($question->type) {
            QuestionType::Select => [$required, Rule::in($question->options ?? [])],
            QuestionType::Checkbox => [$required, 'boolean'],
            QuestionType::Email => [$required, 'email:rfc', 'max:190'],
            QuestionType::Phone => [$required, new BangladeshPhone],
            QuestionType::Text => [$required, 'string', 'max:500'],
        };
    }
}
