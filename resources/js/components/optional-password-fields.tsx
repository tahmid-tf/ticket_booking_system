import { Field, Input } from '@/components/ui/input';
import { useTrans } from '@/hooks/use-trans';

export interface PasswordData {
    password: string;
    password_confirmation: string;
}

interface Props {
    data: PasswordData;
    errors: Partial<Record<keyof PasswordData, string>>;
    onChange: (changes: Partial<PasswordData>) => void;
}

/** Sign-up password: may stay empty, because sign-in also works by SMS code. */
export function OptionalPasswordFields({ data, errors, onChange }: Props) {
    const { t } = useTrans();

    return (
        <>
            <Field label={t('Password (optional)')} htmlFor="password" error={errors.password} hint={t('At least 8 characters. Leave empty to sign in with an SMS code.')}>
                <Input id="password" type="password" autoComplete="new-password" minLength={8} value={data.password} onChange={(event) => onChange({ password: event.target.value })} aria-invalid={Boolean(errors.password)} />
            </Field>
            <Field label={t('Confirm password')} htmlFor="password_confirmation" error={errors.password_confirmation}>
                <Input
                    id="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(event) => onChange({ password_confirmation: event.target.value })}
                    required={data.password !== ''}
                />
            </Field>
        </>
    );
}
