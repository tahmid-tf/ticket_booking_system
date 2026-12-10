import { hmacSha256Hex } from './scanner/hmac';

/**
 * Live QR codes for events that rotate them (see App\Support\Tickets\RotatingCode).
 * "T2.{ulid}.{step}.{signature}": step counts 30-second windows since the
 * epoch and the signature is an HMAC of the step with a per-ticket key.
 */
export const ROTATING_STEP_SECONDS = 30;
export const ROTATING_TOLERANCE_STEPS = 2;
export const ROTATING_CODE = /^T2\.([0-9a-z]{26})\.(\d{1,12})\.([0-9a-f]{16})$/i;

export function currentStep(now: number = Date.now()): number {
    return Math.floor(now / 1000 / ROTATING_STEP_SECONDS);
}

/** The per-ticket key, as scanners derive it from the event secret. */
export function rotationKey(eventSecret: string, ticketUlid: string): Promise<string> {
    return hmacSha256Hex(eventSecret, `rot:${ticketUlid.toLowerCase()}`);
}

export async function rotatingPayload(ticketUlid: string, key: string, step: number = currentStep()): Promise<string> {
    const signature = (await hmacSha256Hex(key, String(step))).slice(0, 16);

    return `T2.${ticketUlid}.${step}.${signature}`;
}

export type RotatingCheck = { ulid: string; authentic: boolean; current: boolean };

/**
 * Check a rotating code with the event secret: is it genuine, and is it from
 * around now (allowing for clocks that drift a little)?
 */
export async function checkRotatingCode(code: string, eventSecret: string, now: number = Date.now()): Promise<RotatingCheck | null> {
    const match = code.trim().match(ROTATING_CODE);

    if (!match) {
        return null;
    }

    const [, rawUlid, rawStep, signature] = match;
    const ulid = rawUlid.toLowerCase();
    const step = Number(rawStep);
    const key = await rotationKey(eventSecret, ulid);
    const expected = (await hmacSha256Hex(key, String(step))).slice(0, 16);

    return { ulid, authentic: expected === signature.toLowerCase(), current: Math.abs(step - currentStep(now)) <= ROTATING_TOLERANCE_STEPS };
}
