import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * Combine conditional class names and resolve conflicting Tailwind utilities so callers
 * can override component defaults.
 */
export function cn(...inputs: ClassValue[]): string {
    return twMerge(clsx(inputs));
}
