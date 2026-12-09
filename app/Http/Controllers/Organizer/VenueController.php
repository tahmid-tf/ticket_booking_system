<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VenueController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = $request->attributes->get('organization');
        Gate::authorize('manageEvents', $organization);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255'],
            'city_id' => ['required', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'latitude' => ['nullable', 'numeric', 'between:20,27'],
            'longitude' => ['nullable', 'numeric', 'between:88,93'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200000'],
        ], [
            'latitude.between' => __('Drop the pin inside Bangladesh.'),
            'longitude.between' => __('Drop the pin inside Bangladesh.'),
        ]);

        $venue = $organization->venues()->create($validated + ['slug' => Str::slug($validated['name']).'-'.Str::lower(Str::random(5))]);

        return back()->with('success', __(':name saved.', ['name' => $venue->name]));
    }
}
