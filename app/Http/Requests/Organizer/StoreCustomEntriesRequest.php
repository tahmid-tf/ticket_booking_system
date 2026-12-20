<?php

namespace App\Http\Requests\Organizer;

use App\Rules\BangladeshPhone;
use App\Support\Checkout\CustomEntries;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One or more people an organizer adds by hand, with a shared remark.
 * Who may do this is checked in the controller, against the event's organization.
 */
class StoreCustomEntriesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1', 'max:'.CustomEntries::MAX_PER_BATCH],
            'entries.*.ticket_type_id' => ['required', 'integer'],
            'entries.*.name' => ['required', 'string', 'max:120'],
            'entries.*.phone' => ['required', new BangladeshPhone],
            'entries.*.email' => ['nullable', 'email:rfc', 'max:190'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'entries.*.ticket_type_id' => __('ticket type'),
            'entries.*.name' => __('name'),
            'entries.*.phone' => __('phone'),
            'entries.*.email' => __('email'),
        ];
    }

    /**
     * Prepare each guest for ticket creation using a normalized phone number and null for
     * an omitted email address.
     *
     * @return list<array{ticket_type_id: int, name: string, phone: string, email: ?string}>
     */
    public function entries(): array
    {
        return array_map(fn (array $entry) => [
            'ticket_type_id' => (int) $entry['ticket_type_id'],
            'name' => trim($entry['name']),
            'phone' => PhoneNumber::normalize($entry['phone']),
            'email' => filled($entry['email'] ?? null) ? trim($entry['email']) : null,
        ], $this->validated('entries'));
    }
}
