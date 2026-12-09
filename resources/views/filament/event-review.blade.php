@php($zone = config('brand.display_timezone'))
<div class="space-y-4 text-sm">
    @if ($event->coverUrl())
        <img src="{{ $event->coverUrl() }}" alt="" class="w-full rounded-lg">
    @endif
    <dl class="grid grid-cols-2 gap-2">
        <dt class="text-gray-500">{{ __('Category') }}</dt><dd>{{ $event->category?->name }}</dd>
        <dt class="text-gray-500">{{ __('Starts') }}</dt><dd>{{ $event->starts_at?->timezone($zone)->format('j M Y, g:i a') }}</dd>
        <dt class="text-gray-500">{{ __('Venue') }}</dt><dd>{{ $event->is_online ? __('Online') : $event->venue?->name }}</dd>
    </dl>
    <div class="prose prose-sm max-w-none dark:prose-invert">{!! $event->description !!}</div>
    <table class="w-full">
        <thead><tr class="text-left text-gray-500"><th>{{ __('Ticket') }}</th><th>{{ __('Price') }}</th><th>{{ __('Quantity') }}</th></tr></thead>
        <tbody>
            @foreach ($event->ticketTypes as $type)
                <tr><td>{{ $type->name }}</td><td>{{ \App\Support\Money::format($type->price) }}</td><td>{{ number_format($type->quantity) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</div>
