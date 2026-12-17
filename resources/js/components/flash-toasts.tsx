import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import type { SharedProps } from '@/types';

/**
 * Shows session flash messages (success / error / info) as toasts after each visit.
 */
export function FlashToasts() {
    const { flash } = usePage<SharedProps>().props;

    useEffect(() => {
        if (flash.success) {
            toast.success(flash.success);
        }

        if (flash.error) {
            toast.error(flash.error);
        }

        if (flash.info) {
            toast.info(flash.info);
        }
    }, [flash.success, flash.error, flash.info]);

    return null;
}
