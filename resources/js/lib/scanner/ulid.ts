const ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

/** Lowercase ULID made on the device, so a scan synced twice is stored once. */
export function ulid(time = Date.now()): string {
    let timePart = '';

    for (let i = 0; i < 10; i++) {
        timePart = ALPHABET[time % 32] + timePart;
        time = Math.floor(time / 32);
    }

    const random = crypto.getRandomValues(new Uint8Array(16));

    return timePart + Array.from(random, (byte) => ALPHABET[byte % 32]).join('');
}
