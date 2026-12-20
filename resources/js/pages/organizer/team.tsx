import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Mail, Trash2, UserPlus } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { ManagerAccounts } from '@/components/organizer/manager-accounts';
import { AssignedEvents, ScannerAccounts, type AssignedEvent, type ScannerAccount, type ScannerLogin, type StaffAccount } from '@/components/organizer/scanner-accounts';
import { Button } from '@/components/ui/button';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Badge, Card } from '@/components/ui/primitives';
import { initials } from '@/components/user-menu';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import OrganizerLayout from '@/layouts/organizer-layout';
import { formatEventDate } from '@/lib/dates';
import type { SharedProps } from '@/types';

type Role = 'owner' | 'manager' | 'finance' | 'scanner';

interface Member {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    role: Role;
    is_you: boolean;
    events: AssignedEvent[];
}

interface Invitation {
    id: number;
    contact: string;
    role: Role;
    expires_at: string;
}

const ROLES: Role[] = ['owner', 'manager', 'finance', 'scanner'];

function useRoleText() {
    const { t } = useTrans();
    const features = usePage<SharedProps>().props.organization?.features;

    return {
        label: (role: Role) => ({ owner: t('Owner'), manager: t('Manager'), finance: t('Finance'), scanner: t('Scanner') })[role],
        description: (role: Role) =>
            ({
                owner: features?.payouts ? t('Everything, including team and payouts') : t('Everything, including the team'),
                manager: t('See everything except money; change only what you allow'),
                finance: features?.payouts || features?.billing ? t('Payouts, statements and invoices') : t('See sales, orders and attendees'),
                scanner: t('Check tickets at the gate only'),
            })[role],
    };
}

function InviteForm() {
    const { t } = useTrans();
    const roles = useRoleText();
    const form = useForm<{ contact: string; role: Role }>({ contact: '', role: 'scanner' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.team.invite'), { preserveScroll: true, onSuccess: () => form.reset('contact') });
    };

    return (
        <Card className="p-6">
            <h2 className="flex items-center gap-2 text-lg font-semibold">
                <UserPlus className="size-5" aria-hidden /> {t('Invite a teammate')}
            </h2>
            <form onSubmit={submit} className="mt-5 grid gap-4 sm:grid-cols-[1fr_12rem_auto] sm:items-end">
                <Field label={t('Email or mobile number')} htmlFor="contact" error={form.errors.contact}>
                    <Input id="contact" value={form.data.contact} onChange={(event) => form.setData('contact', event.target.value)} placeholder="name@example.com / 01712 345678" required />
                </Field>
                <Field label={t('Role')} htmlFor="role" error={form.errors.role}>
                    <NativeSelect id="role" value={form.data.role} onChange={(event) => form.setData('role', event.target.value as Role)}>
                        {ROLES.map((role) => (
                            <option key={role} value={role}>
                                {roles.label(role)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Button type="submit" disabled={form.processing}>
                    {t('Send invite')}
                </Button>
            </form>
            <p className="mt-3 text-sm text-muted-foreground">{roles.description(form.data.role)}</p>
        </Card>
    );
}

interface TeamProps {
    members: Member[];
    invitations: Invitation[];
    scannerAccounts: ScannerAccount[];
    managerAccounts: StaffAccount[];
    newScannerLogins: ScannerLogin[];
    canManage: boolean;
}

/** Gate staff use the generated scanner accounts, so inviting people by email or phone is hidden for now. */
const SHOW_INVITE_FORM = false;

/**
 * Manage the organization's team and the shared accounts used by managers and gate staff.
 */
export default function Team({ members, invitations, scannerAccounts, managerAccounts, newScannerLogins, canManage }: TeamProps) {
    const { t, locale } = useTrans();
    const roles = useRoleText();

    const changeRole = (member: Member, role: Role) => router.patch(route('organizer.team.members.update', member.id), { role }, { preserveScroll: true });

    const { confirm, confirmation } = useConfirm();

    const remove = (member: Member) =>
        confirm({
            title: t('Remove :name from the team?', { name: member.name }),
            description: t('They can no longer open your organizer panel.'),
            action: (
                <>
                    <Trash2 /> {t('Yes, remove')}
                </>
            ),
            destructive: true,
            visit: (options) => router.delete(route('organizer.team.members.destroy', member.id), options),
        });

    /** Nothing to manage while you are the only person on the team. */
    const hasTeammates = members.some((member) => !member.is_you);

    return (
        <>
            <Head title={t('Staff accounts')} />
            <div className="grid gap-6">
                {SHOW_INVITE_FORM && canManage && <InviteForm />}

                {hasTeammates && (
                    <Card className="overflow-hidden">
                        <h2 className="border-b px-6 py-4 font-semibold">
                            {t('Members')} <span className="text-muted-foreground">({members.length})</span>
                        </h2>
                        <ul className="divide-y">
                            {members.map((member) => (
                                <li key={member.id} className="flex flex-wrap items-center gap-4 px-6 py-4">
                                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground">{initials(member.name)}</span>
                                    <div className="min-w-[10rem] flex-1">
                                        <p className="font-medium">
                                            {member.name} {member.is_you && <span className="text-muted-foreground">({t('you')})</span>}
                                        </p>
                                        <p className="truncate text-sm text-muted-foreground">{[member.email, member.phone].filter(Boolean).join(' · ')}</p>
                                        {member.role === 'scanner' && <AssignedEvents events={member.events} scanner={canManage ? member : undefined} />}
                                    </div>
                                    {canManage ? (
                                        <div className="ml-14 flex items-center gap-2 sm:ml-0">
                                            <NativeSelect
                                                aria-label={t('Role for :name', { name: member.name })}
                                                value={member.role}
                                                onChange={(event) => changeRole(member, event.target.value as Role)}
                                                className="h-9 w-36"
                                            >
                                                {ROLES.map((role) => (
                                                    <option key={role} value={role}>
                                                        {roles.label(role)}
                                                    </option>
                                                ))}
                                            </NativeSelect>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                className="size-9"
                                                onClick={() => remove(member)}
                                                aria-label={t('Remove :name', {
                                                    name: member.name,
                                                })}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    ) : (
                                        <Badge variant="secondary">{roles.label(member.role)}</Badge>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <ScannerAccounts accounts={scannerAccounts} newLogins={newScannerLogins} canManage={canManage} />
                    <ManagerAccounts accounts={managerAccounts} canManage={canManage} />
                </div>

                {invitations.length > 0 && (
                    <Card className="overflow-hidden">
                        <h2 className="border-b px-6 py-4 font-semibold">{t('Pending invitations')}</h2>
                        <ul className="divide-y">
                            {invitations.map((invitation) => (
                                <li key={invitation.id} className="flex flex-wrap items-center gap-4 px-6 py-4">
                                    <Mail className="size-5 text-muted-foreground" aria-hidden />
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">{invitation.contact}</p>
                                        <p className="text-sm text-muted-foreground">
                                            {roles.label(invitation.role)} ·{' '}
                                            {t('expires :date', {
                                                date: formatEventDate(invitation.expires_at, locale),
                                            })}
                                        </p>
                                    </div>
                                    {canManage && (
                                        <Button variant="ghost" size="sm" onClick={() => router.delete(route('organizer.team.invitations.destroy', invitation.id), { preserveScroll: true })}>
                                            {t('Cancel')}
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>
            {confirmation}
        </>
    );
}

Team.layout = (page: ReactNode) => <OrganizerLayout title="Staff accounts">{page}</OrganizerLayout>;
