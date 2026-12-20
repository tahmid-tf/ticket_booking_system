import { checkRotatingCode } from '../rotating-code';
import { hmacSha256Hex } from './hmac';
import { getSetting, getTicket, getTicketByShortCode, mergeTickets, putTicket, queueScan, queuedScans, removeQueued, setSetting, type LocalTicket } from './store';
import { ulid } from './ulid';

export type ScanResult = 'valid' | 'already_used' | 'invalid' | 'wrong_event' | 'void' | 'expired' | 'event_ended';

export interface Gate {
    id: number;
    name: string;
    ticket_type_ids: number[] | null;
}

export interface ScannerEvent {
    ulid: string;
    title: string;
    starts_at: string;
    secret: string;
    rotating_qr?: boolean;
    requires_id_check?: boolean;
    gates: Gate[];
    ticket_types: { id: number; name: string }[];
}

export interface Verdict {
    result: ScanResult;
    code: string;
    ticket: LocalTicket | null;
    /** Admitted, but this ticket type belongs at another gate. */
    wrongGate: string[] | null;
    /** Staff must match the name to a photo ID. */
    checkId: boolean;
    scannedAt: string;
}

export class RevokedError extends Error {}

const QR = /^T1\.([0-9a-z]{26})\.([0-9a-f]{16})$/i;
const SHORT_CODE = /^\d{12}$/;

/**
 * Decide on a scan with no network: check the QR signature with the event key,
 * then the local ticket list. The scan is queued for the server, which has the
 * final word when two gates disagree.
 */
export async function scan(rawCode: string, event: ScannerEvent, gate: Gate | null, online: boolean): Promise<Verdict> {
    const code = rawCode.trim();
    const scannedAt = new Date().toISOString();
    let ticket: LocalTicket | null = null;
    let result: ScanResult = 'invalid';
    const qr = code.match(QR);
    const rotating = await checkRotatingCode(code, event.secret);
    // Events with live codes only take a fresh rotating code.
    let expired = false;

    if (rotating) {
        ticket = rotating.authentic ? ((await getTicket(rotating.ulid)) ?? { u: rotating.ulid, s: null, t: null, n: null, seat: null, st: 'valid', ci: null, g: null }) : null;
        expired = ticket !== null && !rotating.current;
    } else if (qr) {
        const [, ticketUlid, signature] = qr;
        const authentic = (await hmacSha256Hex(event.secret, ticketUlid.toLowerCase())).slice(0, 16) === signature.toLowerCase();
        // Authentic but not downloaded yet: sold after the last sync.
        ticket = authentic ? ((await getTicket(ticketUlid.toLowerCase())) ?? { u: ticketUlid.toLowerCase(), s: null, t: null, n: null, seat: null, st: 'valid', ci: null, g: null }) : null;
    } else if (SHORT_CODE.test(code)) {
        ticket = (await getTicketByShortCode(code)) ?? null;
    }

    let wrongGate: string[] | null = null;
    expired ||= ticket !== null && event.rotating_qr === true && rotating === null;

    if (ticket && expired) {
        result = 'expired';
    } else if (ticket) {
        if (ticket.st === 'valid') {
            result = 'valid';
            const allowed = event.gates.filter((candidate) => candidate.ticket_type_ids === null || (ticket!.t !== null && candidate.ticket_type_ids.includes(ticket!.t)));

            if (gate && ticket.t !== null && !allowed.some((candidate) => candidate.id === gate.id)) {
                wrongGate = allowed.map((candidate) => candidate.name);
            }

            ticket = { ...ticket, st: 'used', ci: scannedAt, g: gate?.name ?? null };
            await putTicket(ticket);
        } else {
            result = ticket.st === 'used' ? 'already_used' : 'void';
        }
    }

    await queueScan({ ulid: ulid(), code, scanned_at: scannedAt, gate_id: gate?.id ?? null, offline: !online, local_result: result });

    return { result, code, ticket, wrongGate, checkId: result === 'valid' && event.requires_id_check === true, scannedAt };
}

/**
 * Send the device token with each scanner request. A 401 tells the caller to clear the
 * registration, while other errors can leave offline data available for a retry.
 */
async function api<T>(token: string, path: string, init: RequestInit = {}): Promise<T> {
    const response = await fetch(`/api/scanner${path}`, {
        ...init,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${token}`, ...init.headers },
    });

    if (response.status === 401) {
        throw new RevokedError('This scanner was revoked.');
    }

    if (!response.ok) {
        throw new Error(`Scanner API ${response.status}`);
    }

    return response.json() as Promise<T>;
}

export function listEvents(token: string) {
    return api<{ device: { ulid: string; name: string }; events: { ulid: string; title: string; starts_at: string; gates: { id: number; name: string }[] }[] }>(token, '/events');
}

type Manifest = {
    server_time: string;
    full: boolean;
    event: { ulid: string; title: string; starts_at: string; secret: string; rotating_qr: boolean; requires_id_check: boolean };
    gates: Gate[];
    ticket_types: { id: number; name: string }[];
    tickets: LocalTicket[];
};

export interface SyncOutcome {
    event: ScannerEvent;
    pushed: number;
    conflicts: number;
}

/**
 * Push queued scans, then pull tickets changed since the last sync (or the
 * whole list on first run).
 */
export async function sync(token: string, eventUlid: string, full = false): Promise<SyncOutcome> {
    let pushed = 0;
    let conflicts = 0;
    const queue = await queuedScans();

    for (let i = 0; i < queue.length; i += 200) {
        const batch = queue.slice(i, i + 200);
        const { results } = await api<{ results: { ulid: string; result: ScanResult; conflict: boolean; ticket: { u: string; st: LocalTicket['st']; ci: string | null } | null }[] }>(
            token,
            `/events/${eventUlid}/scans`,
            { method: 'POST', body: JSON.stringify({ scans: batch }) },
        );

        for (const outcome of results) {
            if (outcome.ticket) {
                const local = await getTicket(outcome.ticket.u);

                if (local) {
                    await putTicket({ ...local, st: outcome.ticket.st, ci: outcome.ticket.ci });
                }
            }

            conflicts += outcome.conflict ? 1 : 0;
        }

        // Keep the original scan IDs until the server replies. If the response
        // is lost, TicketScanner can recognize the same scans on retry.
        await removeQueued(batch.map((item) => item.ulid));
        pushed += batch.length;
    }

    const since = full ? undefined : await getSetting<string>(`since:${eventUlid}`);
    const manifest = await api<Manifest>(token, `/events/${eventUlid}/manifest${since ? `?since=${encodeURIComponent(since)}` : ''}`);
    await mergeTickets(manifest.tickets, manifest.full);

    const event: ScannerEvent = { ...manifest.event, gates: manifest.gates, ticket_types: manifest.ticket_types };
    await setSetting(`since:${eventUlid}`, manifest.server_time);
    await setSetting('event', event);
    await setSetting('lastSyncAt', new Date().toISOString());

    return { event, pushed, conflicts };
}
