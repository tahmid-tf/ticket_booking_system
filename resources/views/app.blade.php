<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="{{ config('brand.colors.primary') }}">
        @isset($meta)
            <meta name="description" content="{{ $meta['description'] }}">
            <meta name="robots" content="{{ $meta['robots'] }}">
            <link rel="canonical" href="{{ $meta['url'] }}">
            <meta property="og:site_name" content="{{ config('brand.name') }}">
            <meta property="og:type" content="{{ $meta['type'] }}">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ $meta['url'] }}">
            <meta property="og:locale" content="{{ app()->getLocale() === 'bn' ? 'bn_BD' : 'en_US' }}">
            <meta name="twitter:card" content="{{ $meta['image'] ? 'summary_large_image' : 'summary' }}">
            <meta name="twitter:title" content="{{ $meta['title'] }}">
            <meta name="twitter:description" content="{{ $meta['description'] }}">
            @if ($meta['image'])
                <meta property="og:image" content="{{ $meta['image'] }}">
                <meta name="twitter:image" content="{{ $meta['image'] }}">
            @endif
            @if ($meta['json_ld'])
                <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">{!! json_encode($meta['json_ld'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @endif
        @else
            <meta name="description" content="{{ config('brand.tagline') }}">
        @endisset

        <title inertia>{{ $meta['title'] ?? config('brand.name') }}</title>

        <script nonce="{{ Vite::cspNonce() }}">
            (function () {
                try {
                    var theme = localStorage.getItem('theme');
                    var dark = theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                } catch (e) {}
            })();
        </script>

        @fonts
        @routes(null, Vite::cspNonce())
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
        @if (config('services.analytics.script_url') && config('services.analytics.domain'))
            <script defer data-domain="{{ config('services.analytics.domain') }}" src="{{ config('services.analytics.script_url') }}" nonce="{{ Vite::cspNonce() }}"></script>
        @endif
    </head>
    <body class="min-h-screen bg-background font-sans text-foreground antialiased">
        @inertia
    </body>
</html>
