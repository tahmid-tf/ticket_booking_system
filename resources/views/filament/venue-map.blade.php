{{-- A live Google map with a pin, the same embed the organizer's event wizard shows (resources/js/components/google-map.tsx). --}}
@if (filled($latitude) && filled($longitude))
    <iframe
        title="{{ __('Map of :place', ['place' => $place ?: __('the venue')]) }}"
        src="https://www.google.com/maps?{{ http_build_query(['q' => $latitude.','.$longitude, 'z' => 16, 'hl' => app()->getLocale(), 'output' => 'embed']) }}"
        loading="lazy"
        class="h-64 w-full rounded-xl border border-gray-200 dark:border-gray-700"
    ></iframe>
@endif
