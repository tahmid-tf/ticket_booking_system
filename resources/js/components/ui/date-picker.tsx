import { CalendarDays, ChevronLeft, ChevronRight, X } from 'lucide-react';
import { Popover as PopoverPrimitive } from 'radix-ui';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Dates are plain "YYYY-MM-DD" strings, worked on in UTC so a day never
 * shifts with the visitor's time zone.
 */
type Day = { year: number; month: number; day: number };

/**
 * Read the calendar date directly from the form value. Convert the month to the zero-based
 * index used by JavaScript dates.
 */
const toDay = (value: string): Day | null => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    return match ? { year: Number(match[1]), month: Number(match[2]) - 1, day: Number(match[3]) } : null;
};

const toValue = ({ year, month, day }: Day) => `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

const asDate = ({ year, month, day }: Day) => new Date(Date.UTC(year, month, day));

const fromDate = (date: Date): Day => ({ year: date.getUTCFullYear(), month: date.getUTCMonth(), day: date.getUTCDate() });

const addDays = (day: Day, amount: number) => fromDate(new Date(asDate(day).getTime() + amount * 86_400_000));

/**
 * Keep the same day when changing months, or use the last available day. Moving forward
 * from January 31 should stay in February.
 */
const addMonths = (day: Day, amount: number): Day => {
    const first = new Date(Date.UTC(day.year, day.month + amount, 1));
    const lastDay = new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0)).getUTCDate();

    return { year: first.getUTCFullYear(), month: first.getUTCMonth(), day: Math.min(day.day, lastDay) };
};

/** Today in Bangladesh, where the events happen. */
const today = (): Day => {
    const parts = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());

    return toDay(parts) ?? fromDate(new Date());
};

type DatePickerProps = {
    id?: string;
    value?: string;
    onChange: (value: string) => void;
    /** Earliest date that can be picked, "YYYY-MM-DD". */
    min?: string;
    placeholder?: string;
    className?: string;
};

/**
 * A date field that opens a month calendar: click a day, or use the arrow
 * keys, Page Up/Down for months and Enter to pick.
 */
export function DatePicker({ id, value, onChange, min, placeholder, className }: DatePickerProps) {
    const { t, locale } = useTrans();
    const [open, setOpen] = useState(false);
    const selected = value ? toDay(value) : null;
    const minimum = min ? toDay(min) : null;
    const [focused, setFocused] = useState<Day>(selected ?? today());
    const grid = useRef<HTMLDivElement>(null);
    const intl = locale === 'bn' ? 'bn-BD' : 'en-GB';

    const format = useMemo(
        () => ({
            field: new Intl.DateTimeFormat(intl, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }),
            heading: new Intl.DateTimeFormat(intl, { month: 'long', year: 'numeric', timeZone: 'UTC' }),
            weekday: new Intl.DateTimeFormat(intl, { weekday: 'narrow', timeZone: 'UTC' }),
            full: new Intl.DateTimeFormat(intl, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }),
            number: new Intl.NumberFormat(intl),
        }),
        [intl],
    );

    const isBeforeMin = (day: Day) => minimum !== null && toValue(day) < toValue(minimum);
    const isSame = (a: Day | null, b: Day) => a !== null && a.year === b.year && a.month === b.month && a.day === b.day;

    /** Opens on the picked day, or today (or the earliest allowed day). */
    const changeOpen = (next: boolean) => {
        if (next) {
            setFocused(selected ?? (minimum && toValue(today()) < toValue(minimum) ? minimum : today()));
        }

        setOpen(next);
    };

    // Keep keyboard focus on the highlighted day.
    useEffect(() => {
        if (open) {
            grid.current?.querySelector<HTMLButtonElement>(`[data-day="${toValue(focused)}"]`)?.focus({ preventScroll: true });
        }
    }, [focused, open]);

    const weeks = useMemo(() => {
        const first = { year: focused.year, month: focused.month, day: 1 };
        const start = addDays(first, -asDate(first).getUTCDay());

        return Array.from({ length: 6 }, (_, week) => Array.from({ length: 7 }, (_, weekday) => addDays(start, week * 7 + weekday)));
    }, [focused.year, focused.month]);

    const pick = (day: Day) => {
        if (!isBeforeMin(day)) {
            onChange(toValue(day));
            setOpen(false);
        }
    };

    /**
     * Move keyboard focus through the calendar without committing a new date. Home and End
     * move to the edges of the current week.
     */
    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const moves: Record<string, () => Day> = {
            ArrowLeft: () => addDays(focused, -1),
            ArrowRight: () => addDays(focused, 1),
            ArrowUp: () => addDays(focused, -7),
            ArrowDown: () => addDays(focused, 7),
            PageUp: () => addMonths(focused, -1),
            PageDown: () => addMonths(focused, 1),
            Home: () => addDays(focused, -asDate(focused).getUTCDay()),
            End: () => addDays(focused, 6 - asDate(focused).getUTCDay()),
        };

        if (moves[event.key]) {
            event.preventDefault();
            setFocused(moves[event.key]());
        }
    };

    return (
        <PopoverPrimitive.Root open={open} onOpenChange={changeOpen}>
            <div className={cn('relative', className)}>
                <PopoverPrimitive.Trigger
                    id={id}
                    type="button"
                    className={cn(
                        'flex h-11 w-full min-w-0 items-center gap-2 rounded-lg border border-input bg-background px-3 text-left text-base shadow-xs transition-colors outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25 data-[state=open]:border-ring sm:text-sm',
                        selected && 'pr-8',
                    )}
                >
                    <CalendarDays className="size-4 shrink-0 text-muted-foreground" aria-hidden />
                    <span className={cn('truncate', !selected && 'text-muted-foreground')}>
                        {selected ? format.field.format(asDate(selected)) : (placeholder ?? t('Pick a date'))}
                    </span>
                </PopoverPrimitive.Trigger>
                {selected && (
                    <button
                        type="button"
                        onClick={() => onChange('')}
                        className="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label={t('Clear date')}
                    >
                        <X className="size-3.5" aria-hidden />
                    </button>
                )}
            </div>

            <PopoverPrimitive.Portal>
                <PopoverPrimitive.Content
                    align="start"
                    sideOffset={6}
                    collisionPadding={12}
                    onOpenAutoFocus={(event) => {
                        // Start keyboard use on the highlighted day rather than the first button.
                        event.preventDefault();
                        grid.current?.querySelector<HTMLButtonElement>('[tabindex="0"]')?.focus({ preventScroll: true });
                    }}
                    className="z-50 w-72 rounded-xl border bg-popover p-3 text-popover-foreground shadow-lg data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95"
                >
                    <div className="mb-2 flex items-center justify-between">
                        <button
                            type="button"
                            onClick={() => setFocused(addMonths(focused, -1))}
                            className="grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            aria-label={t('Previous month')}
                        >
                            <ChevronLeft className="size-4" aria-hidden />
                        </button>
                        <p className="text-sm font-semibold" aria-live="polite">
                            {format.heading.format(asDate({ ...focused, day: 1 }))}
                        </p>
                        <button
                            type="button"
                            onClick={() => setFocused(addMonths(focused, 1))}
                            className="grid size-8 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground"
                            aria-label={t('Next month')}
                        >
                            <ChevronRight className="size-4" aria-hidden />
                        </button>
                    </div>

                    <div ref={grid} role="grid" onKeyDown={onKeyDown} className="grid grid-cols-7 gap-0.5 text-center">
                        {weeks[0].map((day) => (
                            <span key={`weekday-${toValue(day)}`} role="columnheader" className="pb-1 text-xs font-medium text-muted-foreground">
                                {format.weekday.format(asDate(day))}
                            </span>
                        ))}
                        {weeks.flat().map((day) => {
                            const outside = day.month !== focused.month;
                            const disabled = isBeforeMin(day);
                            const isSelected = isSame(selected, day);
                            const isToday = isSame(today(), day);

                            return (
                                <button
                                    key={toValue(day)}
                                    type="button"
                                    role="gridcell"
                                    data-day={toValue(day)}
                                    tabIndex={isSame(focused, day) ? 0 : -1}
                                    disabled={disabled}
                                    aria-selected={isSelected}
                                    aria-label={format.full.format(asDate(day))}
                                    onClick={() => pick(day)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter' || event.key === ' ') {
                                            event.preventDefault();
                                            pick(day);
                                        }
                                    }}
                                    className={cn(
                                        'grid aspect-square place-items-center rounded-lg text-sm tabular-nums transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring',
                                        outside ? 'text-muted-foreground/60' : 'text-foreground',
                                        !isSelected && !disabled && 'hover:bg-muted',
                                        isToday && !isSelected && 'font-semibold text-primary',
                                        isSelected && 'bg-primary font-semibold text-primary-foreground',
                                        disabled && 'cursor-not-allowed opacity-35',
                                    )}
                                >
                                    {format.number.format(day.day)}
                                </button>
                            );
                        })}
                    </div>

                    <div className="mt-2 flex items-center justify-between border-t pt-2">
                        <button
                            type="button"
                            onClick={() => pick(today())}
                            disabled={isBeforeMin(today())}
                            className="rounded-md px-2 py-1 text-sm font-medium text-primary hover:bg-muted disabled:opacity-40"
                        >
                            {t('Today')}
                        </button>
                        {selected && (
                            <button
                                type="button"
                                onClick={() => {
                                    onChange('');
                                    setOpen(false);
                                }}
                                className="rounded-md px-2 py-1 text-sm text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                {t('Clear')}
                            </button>
                        )}
                    </div>
                </PopoverPrimitive.Content>
            </PopoverPrimitive.Portal>
        </PopoverPrimitive.Root>
    );
}
