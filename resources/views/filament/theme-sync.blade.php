{{--
    One light/dark choice for both panels. The organizer panel keeps it in
    localStorage "theme" (dark, light, or unset for the device setting);
    Filament keeps it in "filament:theme:mode" (dark, light or system). This
    runs before Filament reads its own key, and copies admin changes back.
--}}
<script @if (filled($nonce = \Illuminate\Support\Facades\Vite::cspNonce())) nonce="{{ $nonce }}" @endif>
    (function () {
        try {
            var shared = localStorage.getItem('theme');
            localStorage.setItem('filament:theme:mode', shared === 'dark' || shared === 'light' ? shared : 'system');

            window.addEventListener('theme-changed', function (event) {
                event.detail === 'dark' || event.detail === 'light'
                    ? localStorage.setItem('theme', event.detail)
                    : localStorage.removeItem('theme');
            });
        } catch (error) {
            // Storage can be unavailable (private mode); each panel then keeps its own choice for this visit.
        }
    })();
</script>
