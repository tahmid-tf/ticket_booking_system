import { router, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { getEcho, leaveChannel } from '@/lib/echo';

type Options = {
    /** Private channels need the signed-in user to be allowed by routes/channels.php. */
    private?: boolean;
};

/**
 * Listen for a broadcast event while the page is open. Returns whether the
 * live connection is up, so callers can poll less often (but keep polling
 * as a fallback when it is down).
 */
export function useRealtime(channel: string, event: string, onEvent: () => void, options: Options = {}): boolean {
    const { realtime } = usePage<{ realtime?: boolean }>().props;
    const [connected, setConnected] = useState(false);
    const handler = useRef(onEvent);
    /**
     * Keep the latest callback available to the existing subscription so a render can
     * change what happens on a broadcast without rejoining the channel.
     */
    handler.current = onEvent;

    useEffect(() => {
        const echo = realtime ? getEcho() : null;

        if (!echo) {
            return;
        }

        const subscription = options.private ? echo.private(channel) : echo.channel(channel);
        subscription.listen(`.${event}`, () => handler.current());

        const connection = echo.connector.pusher.connection;
        const update = () => setConnected(connection.state === 'connected');
        connection.bind('state_change', update);
        update();

        return () => {
            connection.unbind('state_change', update);
            leaveChannel(channel);
        };
    }, [realtime, channel, event, options.private]);

    return connected;
}

type LiveReloadOptions = {
    /** Prop names to reload. */
    only: string[];
    channel: string;
    event: string;
    private?: boolean;
    /** Poll interval when there is no live connection. */
    interval: number;
    /** Safety-net poll interval while connected. */
    connectedInterval?: number;
};

/**
 * Reload props when a broadcast arrives, polling quickly when websockets are
 * unavailable and only occasionally while they are connected.
 */
export function useLiveReload({ only, channel, event, interval, connectedInterval = 30_000, ...options }: LiveReloadOptions): boolean {
    const fast = usePoll(interval, { only });
    const slow = usePoll(connectedInterval, { only }, { autoStart: false });

    const connected = useRealtime(channel, event, () => router.reload({ only }), { private: options.private });

    useEffect(() => {
        if (connected) {
            fast.stop();
            slow.start();
        } else {
            slow.stop();
            fast.start();
        }
    }, [connected]);

    return connected;
}
