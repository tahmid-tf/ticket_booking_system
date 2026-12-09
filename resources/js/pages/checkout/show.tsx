import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Building2, CreditCard, Lock, ShieldCheck, Smartphone, Timer } from 'lucide-react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { CountdownTimer, Stepper } from '@/components/ui/controls';
import { Field, Input } from '@/components/ui/input';
import { Card, Separator } from '@/components/ui/primitives';
import { findEvent } from '@/data/mock';
import { buildSeats } from '@/data/seats';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate, formatTime } from '@/lib/dates';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Method = 'bkash' | 'eps' | 'card';
type Step = 0 | 1 | 2;

interface Line {
    label: string;
    quantity: number;
    price: number;
    buyerPrice: number;
}

export default function CheckoutShow({ slug, tickets, seats }: { slug: string; tickets: Record<string, string>; seats: string | null }) {
    const { t, locale } = useTrans();
    const event = findEvent(slug);
    const [step, setStep] = useState<Step>(0);
    const [method, setMethod] = useState<Method>('bkash');
    const [details, setDetails] = useState({ name: '', phone: '', email: '' });
    const [otp, setOtp] = useState('');
    const [processing, setProcessing] = useState(false);

    const lines = useMemo<Line[]>(() => {
        if (seats) {
            const chosen = buildSeats(event.ticketTypes).filter((seat) => seats.split(',').includes(seat.id));

            return chosen.map((seat) => ({ label: `${seat.zone.name} · ${seat.id}`, quantity: 1, price: seat.zone.price, buyerPrice: seat.zone.buyerPrice }));
        }

        return event.ticketTypes
            .filter((type) => Number(tickets?.[type.id] ?? 0) > 0)
            .map((type) => ({ label: type.name, quantity: Number(tickets[type.id]), price: type.price, buyerPrice: type.buyerPrice }));
    }, [event, tickets, seats]);

    const subtotal = lines.reduce((sum, line) => sum + line.price * line.quantity, 0);
    const total = lines.reduce((sum, line) => sum + line.buyerPrice * line.quantity, 0);
    const fees = total - subtotal;

    const methods: { id: Method; label: string; hint: string; icon: typeof Smartphone }[] = [
        { id: 'bkash', label: 'bKash', hint: t('Pay from your bKash account'), icon: Smartphone },
        { id: 'eps', label: t('Nagad, Rocket & banks'), hint: t('Via EPS: mobile wallets and internet banking'), icon: Building2 },
        { id: 'card', label: t('Card'), hint: t('Visa, Mastercard, Amex, including international cards'), icon: CreditCard },
    ];

    const submitDetails = (e: FormEvent) => {
        e.preventDefault();
        setStep(1);
        toast.success(t('We sent a 6-digit code to :phone', { phone: details.phone }));
    };

    const submitOtp = (e: FormEvent) => {
        e.preventDefault();
        setStep(2);
    };

    const pay = () => {
        setProcessing(true);
        window.setTimeout(() => router.visit(route('checkout.success', event.slug)), 900);
    };

    if (lines.length === 0) {
        return (
            <div className="mx-auto max-w-lg px-4 py-20 text-center">
                <h1 className="text-2xl font-bold">{t('Your cart is empty')}</h1>
                <Link href={route('events.show', event.slug)} className="mt-4 inline-block font-semibold text-primary hover:underline">
                    {t('Choose tickets')}
                </Link>
            </div>
        );
    }

    return (
        <>
            <Head title={t('Checkout')} />

            <div className="border-b bg-accent/60">
                <p className="mx-auto flex max-w-5xl items-center gap-2 px-4 py-2.5 text-sm text-accent-foreground">
                    <Timer className="size-4" aria-hidden />
                    {t('Tickets held for you for')} <CountdownTimer seconds={600} onExpire={() => toast.error(t('Your hold expired. Please choose tickets again.'))} />
                </p>
            </div>

            <div className="mx-auto grid max-w-5xl gap-8 px-4 py-8 lg:grid-cols-[1fr_22rem]">
                <div className="min-w-0">
                    <Link href={route('events.show', event.slug)} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
                        <ArrowLeft className="size-4" aria-hidden /> {t('Back to event')}
                    </Link>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight">{t('Checkout')}</h1>

                    <div className="mt-6">
                        <Stepper steps={[t('Your details'), t('Verify phone'), t('Payment')]} current={step} />
                    </div>

                    {step === 0 && (
                        <form onSubmit={submitDetails} className="mt-8 grid gap-5">
                            <Field label={t('Full name')} htmlFor="name" hint={t('Shown on your ticket')}>
                                <Input id="name" required autoComplete="name" value={details.name} onChange={(e) => setDetails({ ...details, name: e.target.value })} />
                            </Field>
                            <Field label={t('Mobile number')} htmlFor="phone" hint={t('Your tickets arrive by SMS here')}>
                                <div className="flex">
                                    <span className="inline-flex items-center rounded-l-lg border border-r-0 bg-muted px-3 text-sm text-muted-foreground">+880</span>
                                    <Input
                                        id="phone"
                                        required
                                        type="tel"
                                        inputMode="numeric"
                                        autoComplete="tel-national"
                                        pattern="0?1[3-9][0-9]{8}"
                                        placeholder="17XXXXXXXX"
                                        className="rounded-l-none"
                                        value={details.phone}
                                        onChange={(e) => setDetails({ ...details, phone: e.target.value })}
                                    />
                                </div>
                            </Field>
                            <Field label={t('Email')} htmlFor="email" hint={t('For your PDF tickets and receipt')}>
                                <Input id="email" required type="email" autoComplete="email" value={details.email} onChange={(e) => setDetails({ ...details, email: e.target.value })} />
                            </Field>
                            <Button type="submit" size="lg" className="w-full sm:w-auto">
                                {t('Continue')}
                            </Button>
                            <p className="text-xs text-muted-foreground">{t('No account needed. You can find your tickets later with your phone number.')}</p>
                        </form>
                    )}

                    {step === 1 && (
                        <form onSubmit={submitOtp} className="mt-8 grid max-w-sm gap-5">
                            <Field label={t('Enter the 6-digit code')} htmlFor="otp" hint={t('Sent by SMS to +880 :phone', { phone: details.phone })}>
                                <Input
                                    id="otp"
                                    required
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    pattern="[0-9]{6}"
                                    maxLength={6}
                                    className="h-14 text-center text-2xl font-semibold tracking-[0.5em]"
                                    value={otp}
                                    onChange={(e) => setOtp(e.target.value.replace(/\D/g, ''))}
                                />
                            </Field>
                            <div className="flex flex-wrap gap-3">
                                <Button type="submit" size="lg">
                                    {t('Verify')}
                                </Button>
                                <Button type="button" variant="ghost" size="lg" onClick={() => setStep(0)}>
                                    {t('Change number')}
                                </Button>
                            </div>
                        </form>
                    )}

                    {step === 2 && (
                        <div className="mt-8">
                            <fieldset>
                                <legend className="font-semibold">{t('How would you like to pay?')}</legend>
                                <div className="mt-4 grid gap-3">
                                    {methods.map(({ id, label, hint, icon: Icon }) => (
                                        <label
                                            key={id}
                                            className={cn(
                                                'flex cursor-pointer items-center gap-4 rounded-xl border p-4 transition-colors',
                                                method === id ? 'border-primary bg-accent/50 ring-1 ring-primary' : 'hover:border-foreground/30',
                                            )}
                                        >
                                            <input type="radio" name="method" value={id} checked={method === id} onChange={() => setMethod(id)} className="sr-only" />
                                            <span className="grid size-10 place-items-center rounded-lg bg-muted">
                                                <Icon className="size-5" aria-hidden />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block font-semibold">{label}</span>
                                                <span className="block text-sm text-muted-foreground">{hint}</span>
                                            </span>
                                            <span className={cn('size-5 rounded-full border-2', method === id ? 'border-[6px] border-primary' : 'border-input')} aria-hidden />
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <Button size="lg" className="mt-6 w-full" onClick={pay} disabled={processing}>
                                <Lock /> {processing ? t('Redirecting to payment…') : t('Pay :amount', { amount: formatMoney(total, { locale }) })}
                            </Button>
                            <p className="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted-foreground">
                                <ShieldCheck className="size-3.5" aria-hidden /> {t('You pay on the secure page of your bank or wallet. We never see your PIN or card number.')}
                            </p>
                        </div>
                    )}
                </div>

                <aside className="lg:sticky lg:top-24 lg:self-start">
                    <Card className="p-5">
                        <h2 className="font-semibold">{event.title}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {formatEventDate(event.startsAt, locale)} · {formatTime(event.startsAt, locale)} · {event.venue}
                        </p>
                        <Separator className="my-4" />
                        <ul className="space-y-2 text-sm">
                            {lines.map((line) => (
                                <li key={line.label} className="flex justify-between gap-4">
                                    <span>
                                        {line.quantity} × {line.label}
                                    </span>
                                    <span className="tabular-nums">{formatMoney(line.price * line.quantity, { locale })}</span>
                                </li>
                            ))}
                            <li className="flex justify-between gap-4 text-muted-foreground">
                                <span>{t('Service & payment fees')}</span>
                                <span className="tabular-nums">{formatMoney(fees, { locale })}</span>
                            </li>
                        </ul>
                        <Separator className="my-4" />
                        <div className="flex items-baseline justify-between">
                            <span className="font-semibold">{t('Total')}</span>
                            <span className="text-xl font-bold tabular-nums">{formatMoney(total, { locale })}</span>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">{t('Includes VAT. No other charges.')}</p>
                    </Card>
                </aside>
            </div>
        </>
    );
}

CheckoutShow.layout = (page: ReactNode) => <PublicLayout hideBottomNav>{page}</PublicLayout>;
