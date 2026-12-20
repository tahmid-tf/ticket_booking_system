import { useForm } from '@inertiajs/react';
import { KeyRound, MoreHorizontal, Pencil, ShieldCheck, Snowflake, Sun, Trash2, UserPlus, Wand2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DeletedAccounts, EditDialog, FrozenBadge, LoginDetails, PasswordDialog, useStaffAccountActions, type StaffAccount } from '@/components/organizer/scanner-accounts';
import { Button, buttonVariants } from '@/components/ui/button';
import { Field, Input } from '@/components/ui/input';
import { Menu, MenuContent, MenuItem, MenuTrigger } from '@/components/ui/menu';
import { Dialog, DialogContent } from '@/components/ui/overlay';
import { Card } from '@/components/ui/primitives';
import { initials } from '@/components/user-menu';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/** A random 12-character password without look-alike characters, for the organizer to hand over. */
function randomPassword(): string {
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    const bytes = crypto.getRandomValues(new Uint32Array(12));

    return Array.from(bytes, (byte) => alphabet[byte % alphabet.length]).join('');
}

/**
 * Create a manager login and clear the form on close so the next account starts with an
 * empty password field.
 */
function CreateManagerDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useTrans();
    const form = useForm({ name: '', email: '', phone: '', password: '' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(route('organizer.team.managers.store'), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={(isOpen) => !isOpen && close()}>
            <DialogContent title={t('Create manager account')} description={t('Managers see your events, orders, attendees and check-ins but cannot change them. They can add custom entries and ask you to delete tickets.')}>
                <form onSubmit={submit} className="grid gap-4">
                    <Field label={t('Name')} htmlFor="manager-name" error={form.errors.name}>
                        <Input id="manager-name" value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} required autoFocus maxLength={255} />
                    </Field>
                    <Field label={t('Login email')} htmlFor="manager-email" error={form.errors.email}>
                        <Input id="manager-email" type="email" value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} placeholder="name@example.com" required maxLength={255} />
                    </Field>
                    <Field label={t('Mobile number (optional)')} htmlFor="manager-phone" error={form.errors.phone}>
                        <Input id="manager-phone" type="tel" value={form.data.phone} onChange={(event) => form.setData('phone', event.target.value)} placeholder="01712 345678" />
                    </Field>
                    <Field label={t('Password')} htmlFor="manager-password" hint={t('At least 8 characters. You can see it here later.')} error={form.errors.password}>
                        <div className="flex gap-2">
                            <Input
                                id="manager-password"
                                type="text"
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(event) => form.setData('password', event.target.value)}
                                required
                                minLength={8}
                                className="font-mono"
                            />
                            <Button type="button" variant="outline" onClick={() => form.setData('password', randomPassword())}>
                                <Wand2 /> {t('Generate')}
                            </Button>
                        </div>
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={close}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {t('Create account')}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Create and manage team logins. Owners choose what each manager can change on the Manager
 * access page.
 */
export function ManagerAccounts({ accounts, canManage }: { accounts: StaffAccount[]; canManage: boolean }) {
    const { t } = useTrans();
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState<StaffAccount | null>(null);
    const [settingPassword, setSettingPassword] = useState<StaffAccount | null>(null);
    const active = accounts.filter((account) => account.deleted_at === null);
    const deleted = accounts.filter((account) => account.deleted_at !== null);
    const { remove, freeze, unfreeze, restore, confirmation } = useStaffAccountActions(t('They are signed out and can no longer see your organization. You can restore the account later.'));

    return (
        <Card className="overflow-hidden">
            <div className="flex flex-wrap items-center gap-3 border-b px-6 py-4">
                <div className="min-w-0 flex-1 basis-64">
                    <h2 className="flex items-center gap-2 font-semibold">
                        <ShieldCheck className="size-4 shrink-0" aria-hidden /> {t('Manager accounts')} <span className="text-muted-foreground">({active.length})</span>
                    </h2>
                    <p className="mt-0.5 text-sm text-muted-foreground">{t('View-only logins for your office staff. They can add custom entries and ask you to delete tickets.')}</p>
                </div>
                {canManage && (
                    <Button size="sm" onClick={() => setCreating(true)}>
                        <UserPlus /> {t('Add manager account')}
                    </Button>
                )}
            </div>

            {active.length === 0 ? (
                <p className="px-6 py-8 text-center text-sm text-muted-foreground">{accounts.length === 0 ? t('No manager accounts yet.') : t('All manager accounts are deleted.')}</p>
            ) : (
                <ul className="divide-y">
                    {active.map((account) => (
                        <li key={account.id} className="flex items-start gap-4 px-6 py-4">
                            <span className="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-sm font-semibold text-accent-foreground">{initials(account.name)}</span>
                            <div className="min-w-0 flex-1">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    {account.name}
                                    {account.frozen_at && <FrozenBadge />}
                                </p>
                                <p className="truncate font-mono text-xs text-muted-foreground">{account.email}</p>
                                {account.phone && <p className="text-sm text-muted-foreground">{account.phone}</p>}
                                {canManage && <LoginDetails account={account} />}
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

            <CreateManagerDialog open={creating} onClose={() => setCreating(false)} />
            {editing && <EditDialog account={editing} title={t('Edit manager account')} description={t('The login email stays the same.')} onClose={() => setEditing(null)} />}
            {settingPassword && <PasswordDialog account={settingPassword} onClose={() => setSettingPassword(null)} />}
            {confirmation}
        </Card>
    );
}
