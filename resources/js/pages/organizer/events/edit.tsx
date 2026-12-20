import { Head, Link } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useEffect, useRef, type ReactNode } from 'react';
import { BasicsStep } from '@/components/event-wizard/basics-step';
import { PublishStep } from '@/components/event-wizard/publish-step';
import { ScheduleStep } from '@/components/event-wizard/schedule-step';
import { TicketsStep } from '@/components/event-wizard/tickets-step';
import { Badge } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { STATUS_BADGE, STATUS_LABEL, WIZARD_STEPS, type EditorProps, type WizardStep } from '@/lib/events';
import { cn } from '@/lib/utils';

const STEP_LABELS: Record<WizardStep, string> = {
    basics: 'Basics',
    schedule: 'When & where',
    tickets: 'Seats & prices',
    publish: 'Review & publish',
};

function StepNav({ props }: { props: EditorProps }) {
    const { t } = useTrans();
    const { event, step, checklist } = props;
    const current = WIZARD_STEPS.indexOf(step);
    const listRef = useRef<HTMLOListElement>(null);

    useEffect(() => {
        const list = listRef.current;
        const active = list?.querySelector<HTMLElement>('[aria-current="step"]');

        if (list && active) {
            list.scrollLeft = active.offsetLeft - (list.clientWidth - active.offsetWidth) / 2;
        }
    }, [step]);
    const stepDone = (name: WizardStep) => event !== null && checklist.filter((item) => item.step === name).every((item) => item.done) && checklist.some((item) => item.step === name);

    return (
        <nav aria-label={t('Event setup steps')} className="min-w-0">
            <ol ref={listRef} className="relative flex gap-1 overflow-x-auto">
                {WIZARD_STEPS.map((name, index) => {
                    const active = index === current;
                    const content = (
                        <>
                            <span className={cn('grid size-6 shrink-0 place-items-center rounded-full text-xs font-bold', active ? 'bg-primary text-primary-foreground' : stepDone(name) ? 'bg-success/15 text-success' : 'bg-muted text-muted-foreground')}>
                                {stepDone(name) && !active ? <Check className="size-3.5" /> : index + 1}
                            </span>
                            <span className="whitespace-nowrap">{t(STEP_LABELS[name])}</span>
                        </>
                    );
                    const classes = cn('flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium', active ? 'bg-accent text-accent-foreground' : 'text-muted-foreground');

                    return (
                        <li key={name}>
                            {event ? (
                                <Link href={route('organizer.events.edit', [event.ulid, name])} className={cn(classes, !active && 'hover:bg-muted')} aria-current={active ? 'step' : undefined}>
                                    {content}
                                </Link>
                            ) : (
                                <span className={cn(classes, !active && 'opacity-60')} aria-current={active ? 'step' : undefined}>
                                    {content}
                                </span>
                            )}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

/**
 * Start with the basics to create a draft. The remaining steps use that draft to save the
 * schedule, tickets and publishing choices.
 */
export default function EventEditor(props: EditorProps) {
    const { t } = useTrans();
    const { event, step } = props;

    return (
        <>
            <Head title={event ? event.title : t('Create event')} />
            <div className="mx-auto grid max-w-5xl grid-cols-1 gap-6">
                <div className="flex flex-wrap items-center gap-3">
                    <h2 className="text-xl font-bold">{event ? event.title : t('Create an event')}</h2>
                    {event && <Badge variant={STATUS_BADGE[event.status]}>{t(STATUS_LABEL[event.status])}</Badge>}
                    {event && (
                        <Link href={route('organizer.events.index')} className="ml-auto text-sm text-muted-foreground hover:text-foreground">
                            {t('All events')}
                        </Link>
                    )}
                </div>
                <StepNav props={props} />
                {step === 'basics' && <BasicsStep key={event?.ulid ?? 'new'} {...props} />}
                {event && step === 'schedule' && <ScheduleStep {...props} event={event} />}
                {event && step === 'tickets' && <TicketsStep {...props} event={event} />}
                {event && step === 'publish' && <PublishStep {...props} event={event} />}
            </div>
        </>
    );
}

EventEditor.layout = (page: ReactNode) => <OrganizerLayout title="Events">{page}</OrganizerLayout>;
