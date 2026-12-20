import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, ScanLine, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { ScanResult } from '@/components/organizer/check-in-scanner';
import { ScanResultBadge } from '@/components/organizer/status-badges';
import { Pagination, type Paginated } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input, NativeSelect } from '@/components/ui/input';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate, formatTime } from '@/lib/dates';

type Sort = 'time' | 'number' | 'name' | 'event';

interface ScanRow {
    ulid: string;
    result: ScanResult;
    number: string | null;
    holder: string | null;
    type: string | null;
    event: { ulid: string; title: string };
    by: string | null;
    by_role: 'organizer' | 'scanner' | null;
    scanned_at: string;
}

interface Props {
    scans: Paginated<ScanRow>;
    filters: { search: string; event: string; result: string; sort: Sort; direction: 'asc' | 'desc' };
    events: { ulid: string; title: string }[];
}

/**
 * Review accepted and refused scans across events, including who was working the gate at the
 * time.
 */
export default function ScansIndex({ scans, filters, events }: Props) {
    const { t, locale } = useTrans();
    const [search, setSearch] = useState(filters.search);
    const isFiltered = filters.search !== '' || filters.event !== '' || filters.result !== '';

    const apply = (changes: Partial<Props['filters']>) => {
        const next = { ...filters, search, ...changes };
        router.get(route('organizer.scans.index'), Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '')), { preserveState: true, preserveScroll: true, replace: true });
    };

    /**
     * Start time sorting with the newest scans and other columns in ascending order.
     * Selecting the same column again reverses it.
     */
    const sortBy = (sort: Sort) => {
        const first = sort === 'time' ? 'desc' : 'asc';
        apply({ sort, direction: filters.sort !== sort ? first : filters.direction === 'asc' ? 'desc' : 'asc' });
    };

    const sortHeader = (sort: Sort, label: string) => {
        const active = filters.sort === sort;
        const Icon = !active ? ArrowUpDown : filters.direction === 'asc' ? ArrowUp : ArrowDown;

        return (
            <th scope="col" className="px-4 py-2.5 font-medium" aria-sort={active ? (filters.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
                <button type="button" onClick={() => sortBy(sort)} className={`inline-flex items-center gap-1.5 hover:text-foreground ${active ? 'text-foreground' : ''}`}>
                    {label} <Icon className="size-3.5" aria-hidden />
                </button>
            </th>
        );
    };

    return (
        <OrganizerLayout title={t('Check-in history')}>
            <Head title={t('Check-in history')} />

            <div className="grid grid-cols-1 gap-4">
                <div className="flex flex-wrap items-center gap-2">
                    <form
                        className="flex min-w-[16rem] flex-1 gap-2"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            apply({});
                        }}
                    >
                        <Input aria-label={t('Search check-ins')} placeholder={t('Name or ticket number')} value={search} onChange={(e) => setSearch(e.target.value)} maxLength={100} />
                        <Button type="submit" variant="outline" aria-label={t('Search')}>
                            <Search />
                        </Button>
                    </form>
                    <NativeSelect aria-label={t('Event')} value={filters.event} onChange={(e) => apply({ event: e.target.value })} className="w-auto max-w-[16rem]">
                        <option value="">{t('All events')}</option>
                        {events.map((event) => (
                            <option key={event.ulid} value={event.ulid}>
                                {event.title}
                            </option>
                        ))}
                    </NativeSelect>
                    <NativeSelect aria-label={t('Result')} value={filters.result} onChange={(e) => apply({ result: e.target.value })} className="w-auto">
                        <option value="">{t('All results')}</option>
                        <option value="valid">{t('Checked in')}</option>
                        <option value="already_used">{t('Already checked in')}</option>
                        <option value="rejected">{t('Rejected')}</option>
                    </NativeSelect>
                </div>

                {scans.data.length === 0 ? (
                    <EmptyState icon={<ScanLine />} title={isFiltered ? t('No check-ins match') : t('No check-ins yet')} body={isFiltered ? undefined : t('Every ticket you scan or check in by hand appears here.')} />
                ) : (
                    <Card className="overflow-hidden">
                        <div className="relative overflow-x-auto">
                            <table className="w-full min-w-[52rem] text-sm">
                                <thead className="border-b bg-muted/40 text-left text-muted-foreground">
                                    <tr>
                                        {sortHeader('number', t('Ticket number'))}
                                        {sortHeader('name', t('Name'))}
                                        {sortHeader('event', t('Event'))}
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Result')}</th>
                                        {sortHeader('time', t('Time'))}
                                        <th scope="col" className="px-4 py-2.5 font-medium">{t('Scanned by')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {scans.data.map((scan) => (
                                        <tr key={scan.ulid} className="hover:bg-muted/30">
                                            <td className="px-4 py-3 font-mono text-xs font-semibold">{scan.number ?? '—'}</td>
                                            <td className="px-4 py-3">
                                                {scan.holder ?? '—'}
                                                {scan.type && <span className="block text-xs text-muted-foreground">{scan.type}</span>}
                                            </td>
                                            <td className="max-w-[14rem] truncate px-4 py-3">
                                                <Link href={route('organizer.check-in.show', scan.event.ulid)} className="hover:underline">
                                                    {scan.event.title}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-3">
                                                <ScanResultBadge result={scan.result} />
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground tabular-nums">
                                                {formatEventDate(scan.scanned_at, locale)} {formatTime(scan.scanned_at, locale)}
                                            </td>
                                            <td className="px-4 py-3 text-muted-foreground">
                                                <span className="flex flex-wrap items-center gap-1.5">
                                                    {scan.by ?? '—'}
                                                    {scan.by_role === 'organizer' && <Badge variant="secondary">{t('Organizer')}</Badge>}
                                                    {scan.by_role === 'scanner' && (
                                                        <Badge variant="outline" className="border-primary/40 text-primary">
                                                            {t('Scanner')}
                                                        </Badge>
                                                    )}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                )}

                <Pagination page={scans} />
            </div>
        </OrganizerLayout>
    );
}
