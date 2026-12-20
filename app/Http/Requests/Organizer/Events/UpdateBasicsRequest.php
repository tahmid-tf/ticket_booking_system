<?php

namespace App\Http\Requests\Organizer\Events;

use App\Enums\EventVisibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Allow incomplete drafts during autosave. Check field formats and limits here, then check
 * readiness in EventPublisher before publishing.
 */
class UpdateBasicsRequest extends FormRequest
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
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('is_active', true)],
            'summary' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:50000'],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30'],
            'lineup' => ['nullable', 'array', 'max:30'],
            'lineup.*' => ['string', 'max:80'],
            'visibility' => ['nullable', Rule::enum(EventVisibility::class)],
        ];
    }
}
