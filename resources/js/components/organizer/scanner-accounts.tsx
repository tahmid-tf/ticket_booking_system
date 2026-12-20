import { Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, Copy, Eye, EyeOff, KeyRound, MoreHorizontal, Pencil, RotateCcw, ScanLine, Snowflake, Sun, Trash2, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Menu, MenuContent, MenuItem, MenuTrigger } from '@/components/ui/menu';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Badge, Card } from '@/components/ui/primitives';
import { initials } from '@/components/user-menu';
import { useConfirm } from '@/hooks/use-confirm';
import { useTrans } from '@/hooks/use-trans';
import { formatEventDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

export interface AssignedEvent {
    ulid: string;
    title: string;
    starts_at: string;
}

/** A login the organizer made: a scanner or a manager account. */
export interface StaffAccount {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    password: string | null;
    deleted_at: string | null;
    frozen_at: string | null;
}

export interface ScannerAccount extends StaffAccount {
    events: AssignedEvent[];
}

export interface ScannerLogin {
    name: string;
    email: string;
    password: string;
}

/**
 * Marks a scanner or manager login that is paused and cannot sign in.
 */
export function FrozenBadge({ className }: { className?: string }) {
    const { t } = useTrans();

    return (
        <Badge variant="outline" className={cn('gap-1 border-sky-500/40 bg-sky-500/15 text-sky-700 dark:text-sky-300', className)}>
            <Snowflake className="size-3" aria-hidden /> {t('Frozen')}
        </Badge>
    );
}

/**
 * Asks before taking a scanner off an event, since they lose access to its check-in straight away.
 */
function DetachDialog({ event, scanner, onClose }: { event: AssignedEvent; scanner: { id: number; name: string }; onClose: () => void }) {
    const { t } = useTrans();
    const [processing, setProcessing] = useState(false);

    const detach = () =>
        router.delete(route('organizer.scanner-assignments.destroy', [event.ulid, scanner.id]), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: onClose,
        });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Remove :name from this event?', { name: scanner.name })}>
                <div className="flex gap-3 rounded-lg border border-destructive/30 bg-destructive/10 p-4 text-sm">
                    <AlertTriangle className="size-5 shrink-0 text-destructive" aria-hidden />
                    <p>{t(':name will no longer be able to check tickets in at :event. You can assign them again later.', { name: scanner.name, event: event.title })}</p>
                </div>
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    <Button variant="destructive" onClick={detach} disabled={processing}>
                        {t('Remove scanner')}
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * The events a scanner works at, as small chips under their name. Pass `scanner` to let the viewer remove them.
 */
export function AssignedEvents({ events, scanner }: { events: AssignedEvent[]; scanner?: { id: number; name: string } }) {
    const { t, locale } = useTrans();
    const [detaching, setDetaching] = useState<AssignedEvent | null>(null);

    if (events.length === 0) {
        return <p className="mt-1 text-xs text-muted-foreground">{t('Not assigned to any event yet')}</p>;
    }

    return (
        <>
            <ul className="mt-2 flex flex-wrap gap-1.5" aria-label={t('Assigned events')}>
                {events.map((event) => (
                    <li key={event.ulid}>
                        <Badge variant="outline" className={cn('font-medium', scanner && 'gap-1 pr-1')}>
                            {event.title} · {formatEventDate(event.starts_at, locale)}
                            {scanner && (
                                <button
                                    type="button"
                                    onClick={() => setDetaching(event)}
                                    className="grid size-5 place-items-center rounded-full text-muted-foreground hover:bg-destructive/15 hover:text-destructive"
                                    aria-label={t('Remove :name from :event', { name: scanner.name, event: event.title })}
                                >
                                    <X className="size-3.5" />
                                </button>
                            )}
                        </Badge>
                    </li>
                ))}
            </ul>
            {scanner && detaching && <DetachDialog event={detaching} scanner={scanner} onClose={() => setDetaching(null)} />}
        </>
    );
}

/**
 * The account's password hidden as dots, with a button to reveal it and one to copy the login.
 */
export function LoginDetails({ account }: { account: StaffAccount }) {
    const { t } = useTrans();
    const [visible, setVisible] = useState(false);
    const [copied, setCopied] = useState(false);

    const copy = () => {
        const text = [`${t('Email')}: ${account.email}`, account.password ? `${t('Password')}: ${account.password}` : null].filter(Boolean).join('\n');
        void navigator.clipboard?.writeText(text).then(() => {
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        });
    };

    return (
        <div className="mt-1 flex flex-wrap items-center gap-1 text-sm">
            <span className="text-muted-foreground">{t('Password')}:</span>
            {account.password ? (
                <>
                    <span className="font-mono">{visible ? account.password : '••••••••'}</span>
                    <Button variant="ghost" size="icon" className="size-7" onClick={() => setVisible(!visible)} aria-label={visible ? t('Hide password') : t('Show password')}>
                        {visible ? <EyeOff /> : <Eye />}
                    </Button>
                </>
            ) : (
                <span className="text-muted-foreground">{t('Not saved. Set a new password to see it here.')}</span>
            )}
            <Button variant="outline" size="sm" className="h-7 gap-1 px-2 text-xs" onClick={copy} aria-label={t('Copy login for :name', { name: account.name })}>
                {copied ? <Check /> : <Copy />} {copied ? t('Copied') : t('Copy login')}
            </Button>
        </div>
    );
}

/**
 * Update the person using a shared login while keeping the account's sign-in email fixed.
 */
export function EditDialog({ account, title, description, onClose }: { account: StaffAccount; title: string; description: string; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ name: account.name, phone: account.phone ?? '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.patch(route('organizer.team.accounts.update', account.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={title} description={description}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Login email')} htmlFor="scanner-email">
                        <Input id="scanner-email" value={account.email} readOnly disabled className="font-mono" />
                    </Field>
                    <Field label={t('Name')} htmlFor="scanner-name" error={form.errors.name}>
                        <Input id="scanner-name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required autoFocus />
                    </Field>
                    <Field label={t('Mobile number (optional)')} htmlFor="scanner-phone" error={form.errors.phone}>
                        <Input id="scanner-phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} placeholder="01712 345678" />
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {t('Save')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Set a new password for the selected staff login without changing the organizer's own
 * credentials.
 */
export function PasswordDialog({ account, onClose }: { account: StaffAccount; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ password: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('organizer.team.accounts.password', account.id), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent title={t('Set password')} description={t('For :email. Anyone signed in with the old password is signed out.', { email: account.email })}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('New password')} htmlFor="scanner-password" hint={t('At least 8 characters.')} error={form.errors.password}>
                        <Input
                            id="scanner-password"
                            type="text"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(event) => form.setData('password', event.target.value)}
                            required
                            minLength={8}
                            autoFocus
                            className="font-mono"
                        />
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {t('Save password')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * New logins with their passwords, shown once right after they are created.
 */
function NewLoginsDialog({ logins }: { logins: ScannerLogin[] }) {
    const { t } = useTrans();
    const [open, setOpen] = useState(logins.length > 0);
    const [copied, setCopied] = useState(false);

    const copyAll = () => {
        const text = logins.map((login) => `${login.name}\t${login.email}\t${login.password}`).join('\n');
        void navigator.clipboard?.writeText(text).then(() => setCopied(true));
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent title={t('Scanner logins created')} description={t('Copy these passwords now. They are not shown again, but you can set a new one any time.')} className="max-w-2xl">
                <div className="relative overflow-x-auto rounded-lg border">
                    <table className="w-full min-w-[30rem] text-sm">
                        <thead className="bg-muted/50 text-left text-muted-foreground">
                            <tr>
                                <th className="px-3 py-2 font-medium">{t('Name')}</th>
                                <th className="px-3 py-2 font-medium">{t('Login email')}</th>
                                <th className="px-3 py-2 font-medium">{t('Password')}</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {logins.map((login) => (
                                <tr key={login.email}>
                                    <td className="px-3 py-2">{login.name}</td>
                                    <td className="px-3 py-2 font-mono text-xs">{login.email}</td>
                                    <td className="px-3 py-2 font-mono text-xs">{login.password}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="mt-4 flex justify-end gap-2">
                    <Button variant="outline" onClick={copyAll}>
                        {copied ? <Check /> : <Copy />} {copied ? t('Copied') : t('Copy all')}
                    </Button>
                    <Button onClick={() => setOpen(false)}>{t('Done')}</Button>
                </div>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Freeze, unfreeze, delete and restore, shared by scanner and manager accounts.
 */
export function useStaffAccountActions(deleteMessage: string) {
    const { t } = useTrans();
    const { confirm, confirmation } = useConfirm();

    return {
        confirmation,
        remove: (account: StaffAccount) =>
            confirm({
                title: t('Delete :name?', { name: account.name }),
                description: deleteMessage,
                action: (
                    <>
                        <Trash2 /> {t('Yes, delete account')}
                    </>
                ),
                destructive: true,
                visit: (options) => router.delete(route('organizer.team.accounts.destroy', account.id), options),
            }),
        freeze: (account: StaffAccount) =>
            confirm({
                title: t('Freeze :name?', { name: account.name }),
                description: t('Whoever is using it is signed out and cannot sign in until you unfreeze it.'),
                action: (
                    <>
                        <Snowflake /> {t('Yes, freeze account')}
                    </>
                ),
                visit: (options) => router.post(route('organizer.team.accounts.freeze', account.id), {}, options),
            }),
        unfreeze: (account: StaffAccount) => router.delete(route('organizer.team.accounts.unfreeze', account.id), { preserveScroll: true }),
        restore: (account: StaffAccount) => router.post(route('organizer.team.accounts.restore', account.id), {}, { preserveScroll: true }),
    };
}

/**
 * Accounts that were deleted, greyed out with a Restore button.
 */
export function DeletedAccounts({ accounts, canManage, onRestore }: { accounts: StaffAccount[]; canManage: boolean; onRestore: (account: StaffAccount) => void }) {
    const { t } = useTrans();

    if (accounts.length === 0) {
        return null;
    }

    return (
        <div className="border-t bg-muted/30 px-6 py-4">
            <h3 className="text-sm font-semibold text-muted-foreground">{t('Deleted accounts')}</h3>
            <ul className="mt-2 divide-y">
                {accounts.map((account) => (
                    <li key={account.id} className="flex flex-wrap items-center gap-3 py-2">
                        <div className="min-w-0 flex-1">
                            <p className="text-sm font-medium text-muted-foreground line-through">{account.name}</p>
                            <p className="truncate font-mono text-xs text-muted-foreground">{account.email}</p>
                        </div>
                        {canManage && (
                            <Button variant="outline" size="sm" onClick={() => onRestore(account)}>
                                <RotateCcw /> {t('Restore')}
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/**
 * Manage shared logins for gate staff. Organizers can change who uses a login without
 * creating a new account for each shift.
 */
export function ScannerAccounts({ accounts, newLogins, canManage }: { accounts: ScannerAccount[]; newLogins: ScannerLogin[]; canManage: boolean }) {
    const { t } = useTrans();
    const [editing, setEditing] = useState<ScannerAccount | null>(null);
    const [settingPassword, setSettingPassword] = useState<ScannerAccount | null>(null);
    const [generating, setGenerating] = useState(false);
    const active = accounts.filter((account) => account.deleted_at === null);
    const deleted = accounts.filter((account) => account.deleted_at !== null);
    const { remove, freeze, unfreeze, restore, confirmation } = useStaffAccountActions(t('They are signed out and can no longer scan. You can restore the account later.'));

    const [confirmingGenerate, setConfirmingGenerate] = useState(false);
    const generate = () =>
        router.post(
            route('organizer.team.scanners.store'),
            {},
            { preserveScroll: true, onStart: () => setGenerating(true), onFinish: () => setGenerating(false), onSuccess: () => setConfirmingGenerate(false) },
        );

    return (
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-b px-6 py-4">
                <div className="min-w-0 flex-1 basis-64">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <ScanLine className="size-4 shrink-0" aria-hidden /> {t('Scanner accounts')} <span className="text-muted-foreground">({active.length})</span>
                    </h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">{t('Shared logins for gate staff. They can only check tickets in at the events you assign them to.')}</p>
                </div>
                {canManage && (
                    <Button size="sm" onClick={() => setConfirmingGenerate(true)} disabled={generating}>
                        {accounts.length === 0 ? t('Generate 6 scanner accounts') : t('Add scanner account')}
                    </Button>
                )}
            </div>

            {active.length === 0 ? (
                <p className="px-6 py-8 text-center text-sm text-muted-foreground">
                    {accounts.length === 0 ? t('No scanner accounts yet. Generate them to give your gate staff a login.') : t('All scanner accounts are deleted.')}
                </p>
            ) : (
                <ul className="divide-y">
                    {active.map((account) => (
                        <li key={account.id} className="flex items-start gap-4 px-6 py-4">
                            <span className="grid size-10 shrink-0 place-items-center rounded-full bg-muted text-sm font-semibold">{initials(account.name)}</span>
                            <div className="min-w-0 flex-1">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    {account.name}
                                    {account.frozen_at && <FrozenBadge />}
                                </p>
                                <p className="truncate font-mono text-xs text-muted-foreground">{account.email}</p>
                                {account.phone && <p className="text-sm text-muted-foreground">{account.phone}</p>}
                                {canManage && <LoginDetails account={account} />}
                                <AssignedEvents events={account.events} scanner={canManage ? account : undefined} />
                            </div>
                            {canManage && (
                                <Menu>
                                    <MenuTrigger className={cn(buttonVariants({ variant: 'ghost', size: 'icon' }), 'size-9 shrink-0')} aria-label={t('Actions for :name', { name: account.name })}>
                                        <MoreHorizontal />
                                    </MenuTrigger>
                                    <MenuContent>
                                        <MenuItem onSelect={() => setEditing(account)}>
                                            <Pencil /> {t('Edit name and phone')}
                                        </MenuItem>
                                        <MenuItem onSelect={() => setSettingPassword(account)}>
                                            <KeyRound /> {t('Set password')}
                                        </MenuItem>
                                        <MenuItem onSelect={() => router.visit(route('organizer.scanner-assignments.index'))}>
                                            <ScanLine /> {t('Assign to events')}
                                        </MenuItem>
                                        {account.frozen_at ? (
                                            <MenuItem onSelect={() => unfreeze(account)}>
                                                <Sun /> {t('Unfreeze account')}
                                            </MenuItem>
                                        ) : (
                                            <MenuItem onSelect={() => freeze(account)}>
                                                <Snowflake /> {t('Freeze account')}
                                            </MenuItem>
                                        )}
                                        <MenuItem onSelect={() => remove(account)} className="text-destructive focus:text-destructive">
                                            <Trash2 /> {t('Delete')}
                                        </MenuItem>
                                    </MenuContent>
                                </Menu>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            <DeletedAccounts accounts={deleted} canManage={canManage} onRestore={restore} />

            {canManage && active.length > 0 && (
                <div className="border-t px-6 py-3 text-sm">
                    <Link href={route('organizer.scanner-assignments.index')} className="font-medium text-primary hover:underline">
                        {t('Assign scanners to events')}
                    </Link>
                </div>
            )}

            <Dialog open={confirmingGenerate} onOpenChange={setConfirmingGenerate}>
                <DialogContent
                    title={accounts.length === 0 ? t('Create 6 scanner accounts?') : t('Create a new scanner account?')}
                    description={t('Each account gets its own login email and password. You can rename, freeze or delete it later.')}
                >
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" onClick={() => setConfirmingGenerate(false)}>
                            {t('Cancel')}
                        </Button>
                        <Button onClick={generate} disabled={generating}>
                            {accounts.length === 0 ? t('Create 6 accounts') : t('Create account')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
            {editing && (
                <EditDialog
                    account={editing}
                    title={t('Edit scanner account')}
                    description={t('Change these when someone else works the gate. The login email stays the same.')}
                    onClose={() => setEditing(null)}
                />
            )}
            {settingPassword && <PasswordDialog account={settingPassword} onClose={() => setSettingPassword(null)} />}
            {confirmation}
            {newLogins.length > 0 && <NewLoginsDialog key={newLogins.map((login) => login.email).join()} logins={newLogins} />}
        </Card>
    );
}
