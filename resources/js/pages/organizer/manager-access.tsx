import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronRight, Eye, Search, ShieldCheck } from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { CheckboxRow } from '@/components/event-wizard/shared';
import { FrozenBadge } from '@/components/organizer/scanner-accounts';
import { Button } from '@/components/ui/button';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { initials } from '@/components/user-menu';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';
import OrganizerLayout from '@/layouts/organizer-layout';
import type { ManagerPermission } from '@/types';

interface Permission {
    value: ManagerPermission;
    label: string;
    description: string;
    group: string;
}

interface Manager {
    id: number;
    name: string;
    email: string | null;
    frozen: boolean;
    permissions: ManagerPermission[];
}

/** "View only" or "3 of 9 allowed", the same in the list and the editor. */
function AccessBadge({ manager, total }: { manager: Manager; total: number }) {
    const { t } = useTrans();

    return manager.permissions.length === 0 ? (
        <Badge variant="secondary" className="shrink-0 gap-1">
            <Eye className="size-3" aria-hidden /> {t('View only')}
        </Badge>
    ) : (
        <Badge variant="accent" className="shrink-0">
            {manager.permissions.length === total ? t('Full access') : t(':count of :total allowed', { count: manager.permissions.length, total })}
        </Badge>
    );
}

/**
 * One manager's permissions as checkboxes grouped by area, saved together.
 */
function ManagerCard({ manager, permissions, onDirtyChange }: { manager: Manager; permissions: Permission[]; onDirtyChange: (dirty: boolean) => void }) {
    const { t } = useTrans();
    const form = useForm<{ permissions: ManagerPermission[] }>({ permissions: manager.permissions });
    const groups = [...new Set(permissions.map((permission) => permission.group))];
    const granted = new Set(form.data.permissions);
    const changed = [...granted].sort().join() !== [...manager.permissions].sort().join();

    useEffect(() => onDirtyChange(changed), [changed, onDirtyChange]);

    const toggle = (value: ManagerPermission, checked: boolean) =>
        form.setData(
            'permissions',
            permissions.map((permission) => permission.value).filter((item) => (item === value ? checked : granted.has(item))),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('organizer.manager-access.update', manager.id), { preserveScroll: true, preserveState: true, onSuccess: () => form.setDefaults() });
    };

    return (
        <Card className="overflow-hidden">
            <form onSubmit={submit}>
                <div className="flex flex-wrap items-center gap-3 border-b px-5 py-4">
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground">{initials(manager.name)}</span>
                    <div className="min-w-0 flex-1">
                        <p className="flex flex-wrap items-center gap-2 font-semibold">
                            {manager.name}
                            {manager.frozen && <FrozenBadge />}
                        </p>
                        {manager.email && <p className="truncate text-sm text-muted-foreground">{manager.email}</p>}
                    </div>
                    <AccessBadge manager={manager} total={permissions.length} />
                </div>

                <div className="grid gap-6 px-5 py-5 sm:grid-cols-2">
                    {groups.map((group) => (
                        <fieldset key={group} className="grid content-start gap-3">
                            <legend className="mb-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">{group}</legend>
                            {permissions
                                .filter((permission) => permission.group === group)
                                .map((permission) => (
                                    <CheckboxRow
                                        key={permission.value}
                                        checked={granted.has(permission.value)}
                                        onChange={(checked) => toggle(permission.value, checked)}
                                        label={permission.label}
                                        hint={permission.description}
                                    />
                                ))}
                        </fieldset>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-2 border-t bg-muted/30 px-5 py-3">
                    <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('permissions', permissions.map((permission) => permission.value))}>
                        {t('Allow all')}
                    </Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('permissions', [])}>
                        {t('View only')}
                    </Button>
                    {form.errors.permissions && <p className="text-sm text-destructive">{form.errors.permissions}</p>}
                    <div className="ml-auto flex items-center gap-2">
                        {changed && (
                            <Button type="button" variant="outline" size="sm" onClick={() => form.reset()}>
                                {t('Undo')}
                            </Button>
                        )}
                        <Button type="submit" size="sm" disabled={!changed || form.processing}>
                            {t('Save access')}
                        </Button>
                    </div>
                </div>
            </form>
        </Card>
    );
}

/** Above this many managers the list gets a search box. */
const SEARCH_FROM = 6;

/**
 * Let an owner choose which actions each manager can take. Save all permissions for one
 * manager together.
 */
export default function ManagerAccess({ managers, permissions }: { managers: Manager[]; permissions: Permission[] }) {
    const { t } = useTrans();
    const [selectedId, setSelectedId] = useState<number | null>(managers[0]?.id ?? null);
    const [query, setQuery] = useState('');
    const [dirty, setDirty] = useState(false);
    const selected = managers.find((manager) => manager.id === selectedId) ?? managers[0];

    const shown = useMemo(() => {
        const needle = query.trim().toLowerCase();

        return needle === '' ? managers : managers.filter((manager) => `${manager.name} ${manager.email ?? ''}`.toLowerCase().includes(needle));
    }, [managers, query]);

    const { confirm, confirmation } = useConfirm();

    const open = (id: number) => {
        setDirty(false);
        setSelectedId(id);
        document.getElementById('manager-access-editor')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    };

    /**
     * Ask before switching managers when the current permissions have unsaved edits.
     * Staying on the same manager keeps the draft intact.
     */
    const select = (id: number) => {
        if (id === selected?.id) {
            return;
        }

        if (!dirty) {
            open(id);

            return;
        }

        confirm({
            title: t('Leave without saving?'),
            description: t('Your changes to the access of :name are lost.', { name: selected.name }),
            action: t('Leave without saving'),
            dismiss: t('Keep editing'),
            destructive: true,
            run: () => open(id),
        });
    };

    return (
        <OrganizerLayout title={t('Manager access')}>
            <Head title={t('Manager access')} />
            <div className="grid max-w-6xl gap-6">
                <p className="max-w-3xl text-sm text-muted-foreground">
                    {t('Every manager can see your events, orders, attendees and check-ins, add custom entries and ask for tickets to be deleted. Tick what each one may also change. Payouts, billing and staff accounts stay with owners.')}
                </p>

                {managers.length === 0 || !selected ? (
                    <EmptyState
                        icon={<ShieldCheck />}
                        title={t('No managers yet')}
                        body={t('Create a manager account first.')}
                        action={
                            <Link href={route('organizer.team')} className="font-semibold text-primary hover:underline">
                                {t('Go to Staff accounts')}
                            </Link>
                        }
                    />
                ) : (
                    <div className="grid items-start gap-6 lg:grid-cols-[18rem_minmax(0,1fr)]">
                        <Card className="overflow-hidden lg:sticky lg:top-24">
                            <div className="flex items-center justify-between border-b px-4 py-3">
                                <h2 className="text-sm font-semibold">{t('Managers')}</h2>
                                <span className="text-xs text-muted-foreground tabular-nums">{managers.length}</span>
                            </div>
                            {managers.length >= SEARCH_FROM && (
                                <div className="border-b p-2">
                                    <label className="relative block">
                                        <span className="sr-only">{t('Search managers')}</span>
                                        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
                                        <input
                                            type="search"
                                            value={query}
                                            onChange={(event) => setQuery(event.target.value)}
                                            placeholder={t('Search managers')}
                                            className="h-9 w-full rounded-lg border border-input bg-background pr-3 pl-8 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/25"
                                        />
                                    </label>
                                </div>
                            )}
                            <ul className="max-h-[28rem] divide-y overflow-y-auto lg:max-h-[calc(100dvh-14rem)]" aria-label={t('Managers')}>
                                {shown.map((manager) => {
                                    const isSelected = manager.id === selected.id;

                                    return (
                                        <li key={manager.id}>
                                            <button
                                                type="button"
                                                onClick={() => select(manager.id)}
                                                aria-current={isSelected ? 'true' : undefined}
                                                className={cn(
                                                    'flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/60',
                                                    isSelected && 'bg-accent/60 hover:bg-accent/60',
                                                )}
                                            >
                                                <span className="grid size-9 shrink-0 place-items-center rounded-full bg-accent text-xs font-semibold text-accent-foreground">{initials(manager.name)}</span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="flex items-center gap-1.5 truncate text-sm font-medium">
                                                        <span className="truncate">{manager.name}</span>
                                                        {manager.frozen && <FrozenBadge />}
                                                    </span>
                                                    <span className="mt-1 flex">
                                                        <AccessBadge manager={manager} total={permissions.length} />
                                                    </span>
                                                </span>
                                                <ChevronRight className={cn('size-4 shrink-0 text-muted-foreground', !isSelected && 'opacity-0')} aria-hidden />
                                            </button>
                                        </li>
                                    );
                                })}
                                {shown.length === 0 && <li className="px-4 py-6 text-center text-sm text-muted-foreground">{t('No managers match.')}</li>}
                            </ul>
                        </Card>

                        <div id="manager-access-editor" className="scroll-mt-24">
                            <ManagerCard key={selected.id} manager={selected} permissions={permissions} onDirtyChange={setDirty} />
                        </div>
                    </div>
                )}
            </div>
            {confirmation}
        </OrganizerLayout>
    );
}
