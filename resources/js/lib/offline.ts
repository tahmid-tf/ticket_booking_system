/**
 * Registers the service worker that keeps tickets available offline. Service
 * workers need a secure context (HTTPS or localhost) and a production build.
 */
export function registerOfflineTickets(): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js')
            .then(() => navigator.serviceWorker.ready)
            .then((registration) => {
                // Assets loaded before the worker took control are not cached yet.
                const urls = performance
                    .getEntriesByType('resource')
                    .map((entry) => entry.name)
                    .filter((name) => name.startsWith(window.location.origin));

                registration.active?.postMessage({ type: 'cache-assets', urls });
            })
            .catch(() => undefined);
    });
}
