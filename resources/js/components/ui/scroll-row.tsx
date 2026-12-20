import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type ComponentProps } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

type ScrollRowProps = ComponentProps<'div'> & {
    /** Classes for the outer wrapper (margins); className goes on the scrolling row. */
    wrapperClassName?: string;
};

/**
 * A horizontally scrolling row (chips, filters). Its edges fade out while
 * there is more to scroll, so it never looks cut off, and on larger screens
 * arrow buttons scroll it for mouse users.
 */
export function ScrollRow({ className, wrapperClassName, children, ...props }: ScrollRowProps) {
    const { t } = useTrans();
    const ref = useRef<HTMLDivElement>(null);
    const [edges, setEdges] = useState({ start: false, end: false });

    /**
     * Check which edges still have content off screen. Ignore a one-pixel difference so
     * rounding does not leave a scroll hint visible.
     */
    const measure = useCallback(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        const overflowing = element.scrollWidth - element.clientWidth > 1;
        setEdges({
            start: overflowing && element.scrollLeft > 1,
            end: overflowing && element.scrollLeft + element.clientWidth < element.scrollWidth - 1,
        });
    }, []);

    useEffect(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(element);

        return () => observer.disconnect();
    }, [measure]);

    const scrollBy = (direction: 1 | -1) => {
        const element = ref.current;
        element?.scrollBy({ left: direction * element.clientWidth * 0.7, behavior: 'smooth' });
    };

    const fade = '3rem';
    const mask =
        edges.start || edges.end
            ? `linear-gradient(to right, ${edges.start ? 'transparent' : '#000'} 0, #000 ${edges.start ? fade : '0px'}, #000 calc(100% - ${edges.end ? fade : '0px'}), ${edges.end ? 'transparent' : '#000'} 100%)`
            : undefined;

    const arrow = 'absolute top-1/2 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full border bg-background text-foreground shadow-sm hover:border-primary hover:text-primary sm:flex';

    return (
        <div className={cn('relative', wrapperClassName)}>
            <div
                ref={ref}
                onScroll={measure}
                className={cn('flex items-center gap-2 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden', className)}
                style={{ maskImage: mask, WebkitMaskImage: mask }}
                {...props}
            >
                {children}
            </div>
            {edges.start && (
                <button type="button" onClick={() => scrollBy(-1)} className={cn(arrow, 'left-0')} aria-label={t('Scroll left')} tabIndex={-1}>
                    <ChevronLeft className="size-4" aria-hidden />
                </button>
            )}
            {edges.end && (
                <button type="button" onClick={() => scrollBy(1)} className={cn(arrow, 'right-0')} aria-label={t('Scroll right')} tabIndex={-1}>
                    <ChevronRight className="size-4" aria-hidden />
                </button>
            )}
        </div>
    );
}
