/**
 * The scanner's offline storage (IndexedDB): settings, the event's ticket list
 * and scans waiting to sync. Survives reloads, airplane mode and app restarts.
 */

export type TicketStatus = 'valid' | 'used' | 'void' | 'transferred';

export interface LocalTicket {
    u: string;
    s: string | null;
    t: number | null;
    n: string | null;
    seat: string | null;
    st: TicketStatus;
    ci: string | null;
    g: string | null;
}

export interface QueuedScan {
    ulid: string;
    code: string;
    scanned_at: string;
    gate_id: number | null;
    offline: boolean;
    local_result: string;
}

const DB_NAME = 'scanner';

let opening: Promise<IDBDatabase> | null = null;

function db(): Promise<IDBDatabase> {
    opening ??= new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);

        request.onupgradeneeded = () => {
            const database = request.result;
            database.createObjectStore('kv');
            const tickets = database.createObjectStore('tickets', { keyPath: 'u' });
            tickets.createIndex('short', 's');
            database.createObjectStore('queue', { keyPath: 'ulid' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

    return opening;
}

function done<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function complete(transaction: IDBTransaction): Promise<void> {
    return new Promise((resolve, reject) => {
        transaction.oncomplete = () => resolve();
        transaction.onerror = () => reject(transaction.error);
        transaction.onabort = () => reject(transaction.error);
    });
}

export async function getSetting<T>(key: string): Promise<T | undefined> {
    return (await done((await db()).transaction('kv').objectStore('kv').get(key))) as T | undefined;
}

export async function setSetting(key: string, value: unknown): Promise<void> {
    const transaction = (await db()).transaction('kv', 'readwrite');
    transaction.objectStore('kv').put(value, key);
    await complete(transaction);
}

export async function deleteSetting(key: string): Promise<void> {
    const transaction = (await db()).transaction('kv', 'readwrite');
    transaction.objectStore('kv').delete(key);
    await complete(transaction);
}

export async function getTicket(ulid: string): Promise<LocalTicket | undefined> {
    return done((await db()).transaction('tickets').objectStore('tickets').get(ulid));
}

export async function getTicketByShortCode(shortCode: string): Promise<LocalTicket | undefined> {
    return done((await db()).transaction('tickets').objectStore('tickets').index('short').get(shortCode));
}

export async function allTickets(): Promise<LocalTicket[]> {
    return done((await db()).transaction('tickets').objectStore('tickets').getAll());
}

export async function putTicket(ticket: LocalTicket): Promise<void> {
    const transaction = (await db()).transaction('tickets', 'readwrite');
    transaction.objectStore('tickets').put(ticket);
    await complete(transaction);
}

/**
 * Apply tickets from the server. A ticket this device already let in is never
 * set back to "valid" by an older server copy.
 */
export async function mergeTickets(tickets: LocalTicket[], replaceAll: boolean): Promise<void> {
    const transaction = (await db()).transaction('tickets', 'readwrite');
    const store = transaction.objectStore('tickets');
    const existing = new Map((await done(store.getAll())).map((ticket) => [ticket.u, ticket]));

    if (replaceAll) {
        store.clear();
    }

    for (const ticket of tickets) {
        const local = existing.get(ticket.u);
        store.put(local?.st === 'used' && ticket.st === 'valid' ? { ...ticket, st: 'used', ci: local.ci, g: local.g } : ticket);
    }

    if (replaceAll) {
        // Keep tickets this device admitted that the server has not seen yet.
        const incoming = new Set(tickets.map((ticket) => ticket.u));
        existing.forEach((ticket) => !incoming.has(ticket.u) && ticket.st === 'used' && store.put(ticket));
    }

    await complete(transaction);
}

export async function clearTickets(): Promise<void> {
    const transaction = (await db()).transaction(['tickets', 'queue'], 'readwrite');
    transaction.objectStore('tickets').clear();
    transaction.objectStore('queue').clear();
    await complete(transaction);
}

export async function queueScan(scan: QueuedScan): Promise<void> {
    const transaction = (await db()).transaction('queue', 'readwrite');
    transaction.objectStore('queue').put(scan);
    await complete(transaction);
}

export async function queuedScans(): Promise<QueuedScan[]> {
    return done((await db()).transaction('queue').objectStore('queue').getAll());
}

export async function removeQueued(ulids: string[]): Promise<void> {
    const transaction = (await db()).transaction('queue', 'readwrite');
    ulids.forEach((id) => transaction.objectStore('queue').delete(id));
    await complete(transaction);
}
