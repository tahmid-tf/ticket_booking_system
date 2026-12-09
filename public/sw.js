/*
 * Offline tickets and the gate scanner. Build assets are cached on first use (their names are
 * content-hashed, so they never go stale); My Tickets and ticket-link pages
 * are network-first with the last good copy kept for when there is no signal.
 */
const ASSETS = 'assets-v1';
const PAGES = 'pages-v1';
const OFFLINE_PAGES = [/^\/scan\/?$/, /^\/scan\.webmanifest$/, /^\/tickets\/?$/, /^\/t\/[^/]+\/[^/]+\/?$/, /^\/o\/[^/]+\/[^/]+\/?$/];

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== ASSETS && key !== PAGES).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// The page tells us what it loaded before this worker took control.
self.addEventListener('message', (event) => {
    if (event.data?.type !== 'cache-assets' || !Array.isArray(event.data.urls)) {
        return;
    }

    const urls = event.data.urls.filter((url) => isAsset(new URL(url, self.location.origin)));
    event.waitUntil(caches.open(ASSETS).then((cache) => cache.addAll(urls)).catch(() => undefined));
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (isAsset(url)) {
        event.respondWith(cacheFirst(request));
    } else if (OFFLINE_PAGES.some((pattern) => pattern.test(url.pathname))) {
        event.respondWith(networkFirst(request));
    }
});

function isAsset(url) {
    return url.pathname.startsWith('/build/') || url.pathname.startsWith('/fonts/');
}

async function cacheFirst(request) {
    const cached = await caches.match(request);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        const cache = await caches.open(ASSETS);
        cache.put(request, response.clone());
    }

    return response;
}

// Inertia visits (JSON) and full page loads (HTML) share a URL, so key them apart.
function pageKey(request) {
    const url = new URL(request.url);

    if (request.headers.get('X-Inertia')) {
        url.searchParams.set('__inertia', '1');
    }

    return url.toString();
}

async function networkFirst(request) {
    const cache = await caches.open(PAGES);

    try {
        const response = await fetch(request);

        if (response.ok) {
            cache.put(pageKey(request), response.clone());
        }

        return response;
    } catch (error) {
        const cached = await cache.match(pageKey(request));

        if (cached) {
            return cached;
        }

        throw error;
    }
}
