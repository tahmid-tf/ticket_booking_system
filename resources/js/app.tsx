import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { startErrorReporting } from '@/lib/monitoring';
import { registerOfflineTickets } from '@/lib/offline';
import { resolvePage } from '@/lib/resolve-page';

const appName = import.meta.env.VITE_APP_NAME || 'Ticketbari';

startErrorReporting();

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: resolvePage,
    setup({ el, App, props }) {
        if (!el) {
            return;
        }

        // Reuse the HTML from ssr.tsx when available. An empty root needs a fresh render.
        if (el.hasChildNodes()) {
            hydrateRoot(el, <App {...props} />);
            return;
        }

        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#E11D48',
        showSpinner: false,
    },
});

registerOfflineTickets();
