{{-- The organizer header's language button: switches to the other language and stays on this page. --}}
@php
    $next = collect(config('brand.locales'))->keys()->first(fn (string $code) => $code !== app()->getLocale()) ?? 'en';
@endphp
<form method="POST" action="{{ route('locale.update', $next) }}" class="hidden sm:block">
    @csrf
    <button type="submit" class="fi-admin-locale-switcher" aria-label="Switch language to {{ config('brand.locales')[$next] }}" lang="{{ $next }}">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="m5 8 6 6" /><path d="m4 14 6-6 2-3" /><path d="M2 5h12" /><path d="M7 2h1" /><path d="m22 22-5-10-5 10" /><path d="M14 18h6" /></svg>
        {{ config('brand.locales')[$next] }}
    </button>
</form>
