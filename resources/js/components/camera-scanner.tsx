import type { Reader } from '@zxing/library';
import { useEffect, useRef, useState } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** A ticket held in front of the camera is read once; it must leave the view this long to be read again. */
const SAME_TICKET_GAP_MS = 2500;

/** Live codes change every 30 seconds, so compare the ticket inside the code ("T2.{ticket}.{step}.{signature}"). */
function ticketKey(code: string): string {
    return code.split('.')[1] ?? code;
}

/** Short beeps via Web Audio: no sound files to download. */
export function scanFeedback(ok: boolean) {
    navigator.vibrate?.(ok ? 80 : [200, 80, 200]);

    try {
        const audio = new AudioContext();
        const tones = ok ? [[880, 0, 0.12]] : [[220, 0, 0.18], [220, 0.25, 0.18]];

        for (const [frequency, start, length] of tones) {
            const oscillator = audio.createOscillator();
            const gain = audio.createGain();
            oscillator.type = ok ? 'sine' : 'square';
            oscillator.frequency.value = frequency;
            gain.gain.value = 0.2;
            oscillator.connect(gain).connect(audio.destination);
            oscillator.start(audio.currentTime + start);
            oscillator.stop(audio.currentTime + start + length);
        }

        setTimeout(() => audio.close(), 800);
    } catch {
        // Audio is a nice-to-have.
    }
}

/**
 * Reads ticket QR codes and barcodes with the device's camera: the back camera
 * on phones, the webcam on computers.
 */
export function CameraScanner({ onCode, paused, className }: { onCode: (code: string) => void; paused: boolean; className?: string }) {
    const { t } = useTrans();
    const videoRef = useRef<HTMLVideoElement>(null);
    const pausedRef = useRef(paused);
    const onCodeRef = useRef(onCode);
    const lastRef = useRef<{ key: string; seenAt: number }>({ key: '', seenAt: 0 });
    const [error, setError] = useState<'insecure' | 'blocked' | null>(null);

    // Refs, so a new callback or page update never restarts the camera.
    pausedRef.current = paused;
    onCodeRef.current = onCode;

    useEffect(() => {
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setError('insecure');
            return;
        }

        let stop: (() => void) | undefined;
        let cancelled = false;

        (async () => {
            // Loaded on demand so the rest of the site never downloads it.
            const [{ BrowserCodeReader }, { Code128Reader, NotFoundException, QRCodeReader }] = await Promise.all([import('@zxing/browser'), import('@zxing/library')]);
            const formats = [new QRCodeReader(), new Code128Reader()];
            // The library's own multi-format reader logs a warning for every frame without a code, and
            // unexpected errors end its scan loop. Here a frame that cannot be read is simply "not found".
            const ticketReader: Reader = {
                decode: (image) => {
                    for (const format of formats) {
                        try {
                            return format.decode(image);
                        } catch {
                            continue;
                        }
                    }

                    throw new NotFoundException();
                },
                reset: () => formats.forEach((format) => format.reset()),
            };
            const reader = new BrowserCodeReader(ticketReader, undefined, { delayBetweenScanAttempts: 150 });

            if (cancelled || !videoRef.current) {
                return;
            }

            const controls = await reader.decodeFromConstraints({ video: { facingMode: 'environment' } }, videoRef.current, (result) => {
                if (!result) {
                    return;
                }

                const code = result.getText();
                const key = ticketKey(code);
                const now = Date.now();
                const isSameTicket = key === lastRef.current.key && now - lastRef.current.seenAt < SAME_TICKET_GAP_MS;

                if (isSameTicket) {
                    lastRef.current.seenAt = now;
                    return;
                }

                if (pausedRef.current) {
                    return;
                }

                lastRef.current = { key, seenAt: now };
                onCodeRef.current(code);
            });

            stop = () => controls.stop();

            if (cancelled) {
                stop();
            }
        })().catch(() => !cancelled && setError('blocked'));

        return () => {
            cancelled = true;
            stop?.();
        };
    }, []);

    if (error) {
        return (
            <p className={cn('grid aspect-square place-items-center rounded-2xl border p-6 text-center text-sm opacity-80', className)}>
                {error === 'insecure'
                    ? t('The camera needs a secure (https) connection. Use a handheld scanner or type the code.')
                    : t('Could not open the camera. Allow camera access, or use a handheld scanner.')}
            </p>
        );
    }

    return (
        <div className={cn('relative aspect-square overflow-hidden rounded-2xl bg-black', className)}>
            <video ref={videoRef} className="size-full object-cover" muted playsInline />
            <div className="pointer-events-none absolute inset-[18%] rounded-2xl border-4 border-white/80" aria-hidden />
        </div>
    );
}
