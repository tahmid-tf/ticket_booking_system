import { Link, router, usePage } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { Button, buttonVariants } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import AuthLayout from '@/layouts/auth-layout';
import { cn } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface InvitationData {
    organization: string;
    role: string;
    inviter: string | null;
    addressedToYou: boolean | null;
}

/**
 * Show a team invitation and let the invited user accept it after signing in.
 */
export default function InvitationShow({ token, invitation }: { token: string; invitation: InvitationData | null }) {
    const { t } = useTrans();
    const { auth } = usePage<SharedProps>().props;

    if (!invitation) {
        return (
            <AuthLayout title={t('Invitation not available')} description={t('This invitation has expired, was cancelled or was already used. Ask the organizer to send a new one.')}>
                <Link href={route('home')} className={cn(buttonVariants({ variant: 'outline' }), 'w-full')}>
                    {t('Go to home page')}
                </Link>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t('Join :organization', { organization: invitation.organization })}>
            <div className="flex items-start gap-3 rounded-xl bg-muted p-4 text-sm">
                <Users className="size-5 shrink-0 text-primary" aria-hidden />
                <p>
                    {invitation.inviter ? t(':inviter invited you to join as :role.', { inviter: invitation.inviter, role: t(invitation.role.charAt(0).toUpperCase() + invitation.role.slice(1)) }) : t('You are invited to join as :role.', { role: invitation.role })}
                </p>
            </div>
            <div className="mt-6 grid gap-3">
                {!auth.user && (
                    <>
                        <p className="text-sm text-muted-foreground">{t('Sign in or create an account with the email or phone number the invitation was sent to.')}</p>
                        <Link href={route('login')} className={cn(buttonVariants(), 'w-full')}>
                            {t('Sign in to accept')}
                        </Link>
                        <Link href={route('register')} className={cn(buttonVariants({ variant: 'outline' }), 'w-full')}>
                            {t('Create an account')}
                        </Link>
                    </>
                )}
                {auth.user && invitation.addressedToYou && (
                    <Button className="w-full" onClick={() => router.post(route('invitations.accept', token))}>
                        {t('Accept invitation')}
                    </Button>
                )}
                {auth.user && invitation.addressedToYou === false && (
                    <p className="rounded-lg bg-warning/15 p-3 text-sm">{t('This invitation was sent to a different email or phone number. Sign in with that account to accept it.')}</p>
                )}
            </div>
        </AuthLayout>
    );
}
