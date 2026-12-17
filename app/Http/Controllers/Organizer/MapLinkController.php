<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Support\Events\GoogleMapsLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Finds the place behind a pasted Google Maps link, for the event wizard's map preview.
 * Nothing is saved here; the wizard saves the location with the event.
 */
class MapLinkController extends Controller
{
    public function __invoke(Request $request, GoogleMapsLink $links): JsonResponse
    {
        $validated = $request->validate(['url' => ['required', 'string', 'max:2048']]);

        $url = GoogleMapsLink::extract($validated['url'])
            ?? throw ValidationException::withMessages(['url' => __('Paste a link shared from Google Maps.')]);

        $location = $links->locate($url)
            ?? throw ValidationException::withMessages(['url' => __('We could not find a place in this link. Open the place in Google Maps, tap Share and copy the link again.')]);

        if (! GoogleMapsLink::isInBangladesh($location['latitude'], $location['longitude'])) {
            throw ValidationException::withMessages(['url' => __('Choose a place inside Bangladesh.')]);
        }

        return response()->json($location + ['map_url' => $url]);
    }
}
