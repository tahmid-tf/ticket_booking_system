import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

let instance: Echo<'reverb'> | null = null;

/**
 * The shared Reverb connection, created on first use. Returns null when the
 * build has no Reverb key, so pages fall back to polling.
 */
export function getEcho(): Echo<'reverb'> | null {
    const key = import.meta.env.VITE_REVERB_APP_KEY as string | undefined;

    if (!key || typeof window === 'undefined') {
        return null;
    }

    if (instance === null) {
        (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;
        const scheme = (import.meta.env.VITE_REVERB_SCHEME as string | undefined) ?? 'https';

        instance = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost: import.meta.env.VITE_REVERB_HOST as string,
            wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
            wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
            forceTLS: scheme === 'https',
            enabledTransports: scheme === 'https' ? ['wss'] : ['ws'],
        });
    }

    return instance;
}

/**
 * Leave a channel, and close the connection once no page is listening, so a
 * websocket server that is down is not retried in the background forever.
 */
export function leaveChannel(channel: string): void {
    if (instance === null) {
        return;
    }

    instance.leave(channel);

    if (Object.keys(instance.connector.channels).length === 0) {
        instance.disconnect();
        instance = null;
    }
}
