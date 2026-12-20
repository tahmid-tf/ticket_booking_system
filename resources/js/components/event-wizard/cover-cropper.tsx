import { router } from '@inertiajs/react';
import { ImagePlus, Trash2 } from 'lucide-react';
import { useCallback, useRef, useState } from 'react';
import Cropper, { type Area } from 'react-easy-crop';
import { EventPoster } from '@/components/event-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { useTrans } from '@/hooks/use-trans';

const OUTPUT_WIDTH = 1600;
const OUTPUT_HEIGHT = 900;
const MAX_BYTES = 15 * 1024 * 1024;

/**
 * Draw just the selected area at the final cover dimensions and encode it as a JPEG before
 * uploading.
 */
async function cropToBlob(source: string, area: Area): Promise<Blob> {
    const image = await new Promise<HTMLImageElement>((resolve, reject) => {
        const element = new Image();
        element.onload = () => resolve(element);
        element.onerror = reject;
        element.src = source;
    });

    const canvas = document.createElement('canvas');
    canvas.width = OUTPUT_WIDTH;
    canvas.height = OUTPUT_HEIGHT;
    canvas.getContext('2d')!.drawImage(image, area.x, area.y, area.width, area.height, 0, 0, OUTPUT_WIDTH, OUTPUT_HEIGHT);

    return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('crop failed'))), 'image/jpeg', 0.88));
}

/**
 * Pick an image, crop it to 16:9 in the browser and upload a 1600×900 JPEG.
 * Without one, shows the generated cover buyers will see.
 */
export function CoverCropper({ eventUlid, coverUrl, title, hue, error, disabled }: { eventUlid: string; coverUrl: string | null; title: string; hue?: number; error?: string; disabled?: boolean }) {
    const { t } = useTrans();
    const input = useRef<HTMLInputElement>(null);
    const [source, setSource] = useState<string | null>(null);
    const [crop, setCrop] = useState({ x: 0, y: 0 });
    const [zoom, setZoom] = useState(1);
    const [area, setArea] = useState<Area | null>(null);
    const [uploading, setUploading] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);

    const onCropComplete = useCallback((_: Area, pixels: Area) => setArea(pixels), []);

    const choose = (file: File | undefined) => {
        setProblem(null);

        if (!file) {
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > MAX_BYTES) {
            setProblem(t('Choose a JPG, PNG or WebP image under 15 MB.'));
            return;
        }

        setZoom(1);
        setCrop({ x: 0, y: 0 });
        setSource(URL.createObjectURL(file));
    };

    /**
     * Release the preview URL and clear the file input so choosing the same image again
     * triggers a new selection.
     */
    const close = () => {
        if (source) {
            URL.revokeObjectURL(source);
        }

        setSource(null);

        if (input.current) {
            input.current.value = '';
        }
    };

    /**
     * Upload the cropped cover separately from the draft. Refresh the event and publish
     * checklist without resetting the rest of the form.
     */
    const upload = async () => {
        if (!source || !area) {
            return;
        }

        setUploading(true);
        const blob = await cropToBlob(source, area);

        router.post(
            route('organizer.events.cover', eventUlid),
            { cover: new File([blob], 'cover.jpg', { type: 'image/jpeg' }) },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                only: ['event', 'checklist', 'errors'],
                onFinish: () => {
                    setUploading(false);
                    close();
                },
            },
        );
    };

    const remove = () => router.delete(route('organizer.events.cover.destroy', eventUlid), { preserveScroll: true, preserveState: true, only: ['event', 'checklist'] });

    return (
        <div className="grid gap-2">
            <div className="relative aspect-video overflow-hidden rounded-xl border bg-muted">
                {coverUrl ? (
                    <img src={coverUrl} alt={t('Cover image')} className="size-full object-cover" />
                ) : (
                    <EventPoster title={title} hue={hue} size="lg" className="size-full" />
                )}
                {!disabled && (
                    <div className="absolute top-2 right-2 flex gap-2">
                        <Button type="button" size="sm" variant="secondary" onClick={() => input.current?.click()}>
                            <ImagePlus /> {coverUrl ? t('Replace') : t('Upload a photo')}
                        </Button>
                        {coverUrl && (
                            <Button type="button" size="sm" variant="secondary" onClick={remove} aria-label={t('Remove cover')}>
                                <Trash2 />
                            </Button>
                        )}
                    </div>
                )}
            </div>
            <p className="text-sm text-muted-foreground">{coverUrl ? t('Remove the photo to use a cover made from your event title.') : t('No photo? Buyers see this cover, made from your event title. Photos work best at 1600×900 or larger.')}</p>
            <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(event) => choose(event.target.files?.[0])} aria-label={t('Cover image')} />
            {(problem || error) && <p className="text-sm text-destructive">{problem ?? error}</p>}

            <Dialog open={source !== null} onOpenChange={(open) => !open && close()}>
                <DialogContent title={t('Crop cover image')} description={t('Drag to position, scroll or use the slider to zoom.')} className="max-w-2xl">
                    <div className="relative aspect-video overflow-hidden rounded-lg bg-black">
                        {source && <Cropper image={source} crop={crop} zoom={zoom} aspect={16 / 9} onCropChange={setCrop} onZoomChange={setZoom} onCropComplete={onCropComplete} />}
                    </div>
                    <label className="mt-4 flex items-center gap-3 text-sm">
                        {t('Zoom')}
                        <input type="range" min={1} max={3} step={0.01} value={zoom} onChange={(event) => setZoom(Number(event.target.value))} className="flex-1 accent-primary" />
                    </label>
                    <div className="mt-4 flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            {t('Cancel')}
                        </Button>
                        <Button type="button" onClick={upload} disabled={uploading || !area}>
                            {uploading ? t('Uploading…') : t('Use this image')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}
