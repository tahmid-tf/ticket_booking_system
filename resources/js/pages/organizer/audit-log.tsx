import { Head, router } from '@inertiajs/react';
import { ChevronDown, History, Search, ShieldAlert } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input, NativeSelect } from '@/components/ui/input';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

export interface AuditEntry {
    id: number;
    at: string;
    actor: string;
    by_admin: boolean;
    action: string;
    subject: string | null;
    details: Record<string, string | number | boolean | null>;
    saves: number;
}

interface Props {
    entries: Paginated<AuditEntry>;
    filters: { search: string; who: '' | 'admin' | 'team' };
}

/**
 * What was submitted with a change, shown on request so the list stays easy to scan.
 */
function Details({ details }: { details: AuditEntry['details'] }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(false);
    const rows = Object.entries(details).filter(([, value]) => value !== null && value !== '');

    if (rows.length === 0) {
        return null;
    }

    return (
        <div className="mt-1">
            <button type="button" onClick={() => setOpen(!open)} className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline" aria-expanded={open}>
                <ChevronDown className={`size-3.5 transition-transform ${open ? 'rotate-180' : ''}`} aria-hidden /> {open ? t('Hide details') : t('Show details')}
            </button>
            {open && (
                <dl className="mt-2 grid max-w-2xl grid-cols-[minmax(6rem,auto)_1fr] gap-x-3 gap-y-1 rounded-lg bg-muted/50 p-3 text-xs">
                    {rows.map(([key, value]) => (
                        <div key={key} className="contents">
                            <dt className="font-mono text-muted-foreground">{key}</dt>
                            <dd className="font-mono break-all">{String(value)}</dd>
                        </div>
                    ))}
                </dl>
            )}
        </div>
    );
}

/**
 * Show who changed the organization's records. Open an entry to inspect the submitted
 * details.
 */
export default function AuditLog({ entries, filters }: Props) {
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };
        router.get(route('organizer.audit-log'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <OrganizerLayout title={t('Audit log')}>
            <Head title={t('Audit log')} />
            <div className="grid gap-4">
                <p className="text-sm text-muted-foreground">{t('Every change made in your organization, by your team or by platform admins. Entries cannot be edited or removed.')}</p>

                <div className="flex flex-wrap items-center gap-2">
                    <form
                        className="flex min-w-[16rem] flex-1 gap-2"
                        onSubmit={(event: FormEvent) => {
                            event.preventDefault();
                            apply({});
                        }}
                    >
                        <Input aria-label={t('Search the audit log')} placeholder={t('Person, item or action')} value={search} onChange={(event) => setSearch(event.target.value)} />
                        <Button type="submit" variant="outline" aria-label={t('Search')}>
                            <Search />
                        </Button>
                    </form>
                    <NativeSelect aria-label={t('Who')} value={filters.who} onChange={(event) => apply({ who: event.target.value as Props['filters']['who'] })} className="w-auto">
                        <option value="">{t('Everyone')}</option>
                        <option value="team">{t('Your team')}</option>
                        <option value="admin">{t('Platform admins')}</option>
                    </NativeSelect>
                </div>

                {entries.data.length === 0 ? (
                    <EmptyState icon={<History />} title={filters.search || filters.who ? t('Nothing matches') : t('No changes recorded yet')} body={t('Changes made from now on appear here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <ul className="divide-y">
                            {entries.data.map((entry) => (
                                <li key={entry.id} className="flex flex-wrap gap-x-4 gap-y-1 px-5 py-3 text-sm">
                                    <span className="w-36 shrink-0 text-muted-foreground">
                                        {formatEventDate(entry.at, locale)}
                                        <span className="block text-xs">{formatTime(entry.at, locale)}</span>
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p>
                                            <span className="font-semibold">{entry.actor}</span>
                                            {entry.by_admin && (
                                                <Badge variant="outline" className="ml-2 gap-1 border-violet-500/40 bg-violet-500/15 text-violet-700 dark:text-violet-300">
                                                    <ShieldAlert className="size-3" aria-hidden /> {t('Platform admin')}
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="mt-0.5">
                                            {entry.action}
                                            {entry.subject && <span className="text-muted-foreground"> · {entry.subject}</span>}
                                            {entry.saves > 1 && <span className="text-xs text-muted-foreground"> ({t(':count saves', { count: entry.saves })})</span>}
                                        </p>
                                        <Details details={entry.details} />
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                <Pagination page={entries} />
            </div>
        </OrganizerLayout>
    );
}
