<?php

namespace App\Http\Requests\Organizer\Events;

use App\Rules\BelongsToCurrentOrganizationOrShared;
use App\Support\Events\GoogleMapsLink;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScheduleRequest extends FormRequest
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
     * Times arrive as local Asia/Dhaka "Y-m-d\TH:i" values from datetime inputs.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_online' => ['boolean'],
            'venue_id' => ['nullable', 'integer', new BelongsToCurrentOrganizationOrShared('venues')],
            'venue_name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:20,27'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:88,93'],
            'map_place' => ['nullable', 'string', 'max:255'],
            'map_url' => ['nullable', 'string', 'max:2048', $this->googleMapsLink(...)],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'doors_at' => ['nullable', 'date', 'before_or_equal:starts_at'],
            'sessions' => ['nullable', 'array', 'max:31'],
            'sessions.*.name' => ['nullable', 'string', 'max:60'],
            'sessions.*.starts_at' => ['required', 'date'],
            'sessions.*.ends_at' => ['nullable', 'date', 'after:sessions.*.starts_at'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_at.after' => __('The event must end after it starts.'),
            'latitude.between' => __('Choose a place inside Bangladesh.'),
            'longitude.between' => __('Choose a place inside Bangladesh.'),
            'doors_at.before_or_equal' => __('Doors should open before the event starts.'),
        ];
    }

    private function googleMapsLink(string $attribute, mixed $value, Closure $fail): void
    {
        if (! GoogleMapsLink::isGoogleMaps((string) $value)) {
            $fail(__('Paste a link shared from Google Maps.'));
        }
    }
}
