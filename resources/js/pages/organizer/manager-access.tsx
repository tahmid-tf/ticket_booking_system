import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, ShieldCheck } from 'lucide-react';
import { type FormEvent } from 'react';
import { CheckboxRow } from '@/components/event-wizard/shared';
import { FrozenBadge } from '@/components/organizer/scanner-accounts';
import { Button } from '@/components/ui/button';
import { Badge, Card, EmptyState } from '@/components/ui/primitives';
import { initials } from '@/components/user-menu';
import { useTrans } from '@/hooks/use-trans';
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

/**
 * One manager's permissions as checkboxes grouped by area, saved together.
 */
function ManagerCard({ manager, permissions }: { manager: Manager; permissions: Permission[] }) {
    const { t } = useTrans();
    const form = useForm<{ permissions: ManagerPermission[] }>({ permissions: manager.permissions });
    const groups = [...new Set(permissions.map((permission) => permission.group))];
    const granted = new Set(form.data.permissions);
    const changed = [...granted].sort().join() !== [...manager.permissions].sort().join();

    const toggle = (value: ManagerPermission, checked: boolean) =>
        form.setData(
            'permissions',
            permissions.map((permission) => permission.value).filter((item) => (item === value ? checked : granted.has(item))),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('organizer.manager-access.update', manager.id), { preserveScroll: true, onSuccess: () => form.setDefaults() });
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
                    {manager.permissions.length === 0 ? (
                        <Badge variant="secondary" className="gap-1">
                            <Eye className="size-3" aria-hidden /> {t('View only')}
                        </Badge>
                    ) : (
                        <Badge variant="accent">{t(':count of :total allowed', { count: manager.permissions.length, total: permissions.length })}</Badge>
                    )}
                </div>

                <div className="grid gap-6 px-5 py-5 md:grid-cols-2">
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

export default function ManagerAccess({ managers, permissions }: { managers: Manager[]; permissions: Permission[] }) {
    const { t } = useTrans();

    return (
        <OrganizerLayout title={t('Manager access')}>
            <Head title={t('Manager access')} />
            <div className="grid max-w-5xl gap-6">
                <p className="text-sm text-muted-foreground">
                    {t('Every manager can see your events, orders, attendees and check-ins, add custom entries and ask for tickets to be deleted. Tick what each one may also change. Payouts, billing and staff accounts stay with owners.')}
                </p>

                {managers.length === 0 ? (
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
                    managers.map((manager) => <ManagerCard key={manager.id} manager={manager} permissions={permissions} />)
                )}
            </div>
        </OrganizerLayout>
    );
}
