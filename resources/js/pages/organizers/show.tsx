import { Head } from '@inertiajs/react';
import { BadgeCheck, CalendarX, Globe } from 'lucide-react';
import type { ReactNode } from 'react';
import { EventCard } from '@/components/event-card';
import { FollowButton } from '@/components/follow-button';
import { EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatLongDate } from '@/lib/dates';
import type { EventCardData } from '@/lib/discovery';

type Organizer = {
    slug: string;
    name: string;
    bio: string | null;
    website: string | null;
    logo_url: string | null;
    verified: boolean;
    followers_count: number;
    is_following: boolean;
    past_events_count: number;
    member_since: string;
};

/**
 * Show an organizer's public profile and events, with the option to follow or unfollow them.
 */
export default function OrganizerShow({ organizer, events }: { organizer: Organizer; events: EventCardData[] }) {
    const { t, locale } = useTrans();
    const host = organizer.website ? organizer.website.replace(/^https?:\/\//, '').replace(/\/$/, '') : null;

    return (
        <>
            <Head title={organizer.name} />

            <section className="border-b bg-[radial-gradient(60%_100%_at_0%_0%,var(--accent),transparent_70%)]">
                <div className="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-center sm:py-14">
                    {organizer.logo_url ? (
                        <img src={organizer.logo_url} alt="" width={96} height={96} className="size-24 rounded-3xl border bg-background object-cover" />
                    ) : (
                        <div className="grid size-24 shrink-0 place-items-center rounded-3xl bg-primary text-4xl font-bold text-primary-foreground" aria-hidden>
                            {organizer.name.charAt(0)}
                        </div>
                    )}
                    <div className="min-w-0 flex-1">
                        <h1 className="flex items-center gap-2 text-3xl font-bold tracking-tight sm:text-4xl">
                            <span className="truncate">{organizer.name}</span>
                            {organizer.verified && <BadgeCheck className="size-7 shrink-0 text-primary" aria-label={t('Verified organizer')} />}
                        </h1>
                        <p className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted-foreground">
                            <span>{t(organizer.followers_count === 1 ? ':count follower' : ':count followers', { count: organizer.followers_count })}</span>
                            <span aria-hidden>·</span>
                            <span>{t(':count upcoming', { count: events.length })}</span>
                            {organizer.past_events_count > 0 && (
                                <>
                                    <span aria-hidden>·</span>
                                    <span>{t(organizer.past_events_count === 1 ? ':count past event' : ':count past events', { count: organizer.past_events_count })}</span>
                                </>
                            )}
                            <span aria-hidden>·</span>
                            <span>{t('Member since :date', { date: formatLongDate(organizer.member_since, locale) })}</span>
                        </p>
                        {host && (
                            <a href={organizer.website!} target="_blank" rel="noopener noreferrer nofollow" className="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-primary hover:underline">
                                <Globe className="size-4" aria-hidden /> {host}
                            </a>
                        )}
                    </div>
                    <FollowButton slug={organizer.slug} following={organizer.is_following} size="default" className="self-start sm:self-center" />
                </div>
            </section>

            <div className="mx-auto max-w-7xl space-y-10 px-4 py-10">
                {organizer.bio && (
                    <section className="max-w-3xl">
                        <h2 className="text-xl font-bold">{t('About')}</h2>
                        <p className="mt-3 leading-relaxed whitespace-pre-line text-muted-foreground">{organizer.bio}</p>
                    </section>
                )}

                <section>
                    <h2 className="mb-4 text-xl font-bold">{t('Upcoming events')}</h2>
                    {events.length > 0 ? (
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {events.map((event, index) => (
                                <EventCard key={event.ulid} event={event} priority={index < 2} />
                            ))}
                        </div>
                    ) : (
                        <EmptyState icon={<CalendarX />} title={t('No upcoming events')} body={t('Follow :name to hear when they announce their next event.', { name: organizer.name })} />
                    )}
                </section>
            </div>
        </>
    );
}

OrganizerShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
