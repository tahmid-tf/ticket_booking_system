import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, CreditCard, FlaskConical, Lock, ShieldCheck, Smartphone, Tag, Timer, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { CountdownTimer, Stepper } from '@/components/ui/controls';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Card, Separator } from '@/components/ui/primitives';
import { TurnstileWidget } from '@/components/turnstile-widget';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatDateRange } from '@/lib/dates';
import { formatBps } from '@/lib/fees';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

type Gateway = 'bkash' | 'eps' | 'stripe';

type Line = { id: number; name: string; seat: string | null; quantity: number; unit_price: number; unit_discount: number; buyer_unit_price: number; total: number };

type Answers = { order: Record<string, string | boolean>; attendees: Record<string, string | boolean>[] };

type CheckoutOrder = {
    ulid: string;
    reference: string;
    expires_at: string;
    buyer: { name: string | null; email: string | null; phone: string | null };
    details_complete: boolean;
    attendees: (string | null)[];
    answers: Answers;
    lines: Line[];
    ticket_count: number;
    subtotal: number;
    discount: number;
    fees: number;
    has_vat: boolean;
    total: number;
    promo_code: string | null;
    promo_discount: { type: 'percent' | 'fixed'; value: number } | null;
};

type Question = { id: number; label: string; type: 'text' | 'select' | 'checkbox' | 'phone' | 'email'; options: string[]; is_required: boolean; per_attendee: boolean };

type CheckoutProps = {
    order: CheckoutOrder;
    event: { slug: string; title: string; starts_at: string | null; ends_at: string | null; venue: string | null; city: string | null; is_online: boolean; requires_phone_otp: boolean; requires_attendee_names: boolean; requires_id_check: boolean; max_per_buyer: number | null };
    questions: Question[];
    phoneVerified: boolean;
    gateways: Gateway[];
    sandbox: boolean;
    turnstileSiteKey: string | null;
};

type DetailsForm = {
    name: string;
    email: string;
    phone: string;
    attendees: string[];
    answers: Answers;
};

/** "+8801712345678" → "1712345678" for the +880 input. */
function nationalNumber(phone: string | null): string {
    return phone ? phone.replace(/^\+880/, '') : '';
}

function secondsUntil(iso: string): number {
    return Math.max(0, Math.round((new Date(iso).getTime() - Date.now()) / 1000));
}

function QuestionInput({ question, id, value, error, onChange }: { question: Question; id: string; value: string | boolean | undefined; error?: string; onChange: (value: string | boolean) => void }) {
    const { t } = useTrans();
    const label = question.is_required ? question.label : `${question.label} (${t('optional')})`;

    if (question.type === 'checkbox') {
        return (
            <div>
                <label htmlFor={id} className="flex items-start gap-2 text-sm">
                    <input id={id} type="checkbox" className="mt-0.5 size-4 shrink-0 accent-primary" checked={value === true} onChange={(e) => onChange(e.target.checked)} />
                    <span>{label}</span>
                </label>
                {error && <p className="mt-1 text-sm text-destructive">{error}</p>}
            </div>
        );
    }

    return (
        <Field label={label} htmlFor={id} error={error}>
            {question.type === 'select' ? (
                <NativeSelect id={id} value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value)} required={question.is_required}>
                    <option value="">{t('Choose…')}</option>
                    {question.options.map((option) => (
                        <option key={option} value={option}>
                            {option}
                        </option>
                    ))}
                </NativeSelect>
            ) : (
                <Input
                    id={id}
                    type={question.type === 'email' ? 'email' : question.type === 'phone' ? 'tel' : 'text'}
                    value={(value as string) ?? ''}
                    required={question.is_required}
                    onChange={(e) => onChange(e.target.value)}
                />
            )}
        </Field>
    );
}

/** How the promo discount adds up. It comes off each ticket's price, and fees are charged on what is left. */
function DiscountDetails({ order }: { order: CheckoutOrder }) {
    const { t, locale } = useTrans();
    const money = (paisa: number) => formatMoney(paisa, { locale });

    // Seated tickets have one line per seat, so the same seat type is added up.
    const discounted = new Map<string, { name: string; quantity: number; each: number }>();

    for (const line of order.lines.filter((item) => item.unit_discount > 0)) {
        const key = `${line.name}-${line.unit_discount}`;
        const quantity = (discounted.get(key)?.quantity ?? 0) + line.quantity;
        discounted.set(key, { name: line.name, quantity, each: line.unit_discount });
    }

    return (
        <div className="mt-1 space-y-0.5 text-xs text-muted-foreground tabular-nums">
            {order.promo_discount && (
                <p>
                    {order.promo_discount.type === 'percent'
                        ? t(':percent off each ticket price, before fees:', { percent: formatBps(order.promo_discount.value) })
                        : t(':amount off each ticket price, before fees:', { amount: money(order.promo_discount.value) })}
                </p>
            )}
            {[...discounted].map(([key, { name, quantity, each }]) => (
                <p key={key}>
                    {name}: {quantity} × {money(each)} = {money(each * quantity)}
                </p>
            ))}
        </div>
    );
}

/**
 * Collect buyer and attendee details while the tickets are on hold. The event determines
 * which questions and phone checks are required.
 */
export default function CheckoutShow({ order, event, questions, phoneVerified, gateways, sandbox, turnstileSiteKey }: CheckoutProps) {
    const [botToken, setBotToken] = useState<string | null>(null);
    const [botError, setBotError] = useState<string | null>(null);
    const { t, locale } = useTrans();
    const [editingDetails, setEditingDetails] = useState(!order.details_complete);
    const [gateway, setGateway] = useState<Gateway>(gateways[0] ?? 'bkash');
    const [paying, setPaying] = useState(false);
    const [codeSent, setCodeSent] = useState(false);

    const needsOtp = event.requires_phone_otp && !phoneVerified;
    const step = editingDetails ? 0 : needsOtp ? 1 : 2;
    const steps = event.requires_phone_otp ? [t('Your details'), t('Verify phone'), t('Payment')] : [t('Your details'), t('Payment')];
    const askAttendees = event.requires_attendee_names || questions.some((question) => question.per_attendee);
    const orderQuestions = questions.filter((question) => !question.per_attendee);
    const attendeeQuestions = questions.filter((question) => question.per_attendee);

    const details = useForm<DetailsForm>({
        name: order.buyer.name ?? '',
        email: order.buyer.email ?? '',
        phone: nationalNumber(order.buyer.phone),
        attendees: Array.from({ length: order.ticket_count }, (_, index) => order.attendees[index] ?? ''),
        answers: {
            order: { ...(order.answers?.order ?? {}) },
            attendees: Array.from({ length: order.ticket_count }, (_, index) => ({ ...(order.answers?.attendees?.[index] ?? {}) })),
        },
    });
    const otp = useForm({ code: '' });
    const promo = useForm({ code: '' });

    const submitDetails = (e: FormEvent) => {
        e.preventDefault();
        details.put(route('checkout.details', order.ulid), { preserveScroll: true, onSuccess: () => setEditingDetails(false) });
    };

    const sendCode = () => {
        router.post(route('checkout.otp.send', order.ulid), {}, { preserveScroll: true, onSuccess: () => setCodeSent(true), onError: (errors) => otp.setError('code', errors.code) });
    };

    const verifyCode = (e: FormEvent) => {
        e.preventDefault();
        otp.post(route('checkout.otp.verify', order.ulid), { preserveScroll: true });
    };

    const applyPromo = (e: FormEvent) => {
        e.preventDefault();
        promo.post(route('checkout.promo', order.ulid), { preserveScroll: true, onSuccess: () => promo.reset() });
    };

    /**
     * Free orders still go through the checkout checks. Include a gateway only when there
     * is a balance to pay.
     */
    const pay = () => {
        const data = { ...(order.total > 0 ? { gateway } : {}), ...(botToken ? { 'cf-turnstile-response': botToken } : {}) };

        router.post(route('checkout.pay', order.ulid), data, {
            onStart: () => setPaying(true),
            onFinish: () => setPaying(false),
            onError: (errors) => setBotError(errors['cf-turnstile-response'] ?? null),
        });
    };
    const waitingForBotCheck = turnstileSiteKey !== null && botToken === null;

    /**
     * Keep shared answers under the order and individual answers at the attendee's
     * position. OrderFulfiller uses that position when issuing each ticket.
     */
    const setAnswer = (scope: 'order' | number, questionId: number, value: string | boolean) => {
        details.setData((data) => {
            if (scope === 'order') {
                return { ...data, answers: { ...data.answers, order: { ...data.answers.order, [questionId]: value } } };
            }

            const attendees = data.answers.attendees.map((set, index) => (index === scope ? { ...set, [questionId]: value } : set));

            return { ...data, answers: { ...data.answers, attendees } };
        });
    };

    const errors = details.errors as Record<string, string | undefined>;

    const methods: { id: Gateway; label: string; hint: string; icon: typeof Smartphone }[] = [
        { id: 'bkash' as const, label: 'bKash', hint: t('Pay from your bKash account'), icon: Smartphone },
        { id: 'eps' as const, label: t('Nagad, Rocket & banks'), hint: t('Via EPS: mobile wallets and internet banking'), icon: Building2 },
        { id: 'stripe' as const, label: t('Card'), hint: t('Visa, Mastercard, Amex, including international cards'), icon: CreditCard },
    ].filter((method) => gateways.includes(method.id));

    return (
        <>
            <Head title={t('Checkout')} />

            <div className="border-b bg-accent/60">
                <p className="mx-auto flex max-w-5xl items-center gap-2 px-4 py-2.5 text-sm text-accent-foreground" role="timer">
                    <Timer className="size-4" aria-hidden />
                    {t('Tickets held for you for')} <CountdownTimer key={order.expires_at} seconds={secondsUntil(order.expires_at)} onExpire={() => router.reload()} />
                </p>
            </div>

            <div className="mx-auto grid max-w-5xl gap-8 px-4 py-8 pb-24 lg:grid-cols-[1fr_22rem]">
                <div className="min-w-0">
                    <button
                        type="button"
                        onClick={() => router.delete(route('checkout.cancel', order.ulid))}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" aria-hidden /> {t('Back to event')}
                    </button>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight">{t('Checkout')}</h1>

                    <div className="mt-6">
                        <Stepper steps={steps} current={event.requires_phone_otp ? step : Math.min(step, 1)} />
                    </div>

                    {step === 0 && (
                        <form onSubmit={submitDetails} className="mt-8 grid gap-5">
                            <Field label={t('Full name')} htmlFor="name" hint={t('Shown on your ticket')} error={errors.name}>
                                <Input id="name" required autoComplete="name" value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} />
                            </Field>
                            <Field label={t('Mobile number')} htmlFor="phone" hint={t('Your tickets arrive by SMS here')} error={errors.phone}>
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
                                        value={details.data.phone}
                                        onChange={(e) => details.setData('phone', e.target.value)}
                                    />
                                </div>
                            </Field>
                            <Field label={t('Email')} htmlFor="email" hint={t('For your PDF tickets and receipt')} error={errors.email}>
                                <Input id="email" required type="email" autoComplete="email" value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} />
                            </Field>

                            {orderQuestions.map((question) => (
                                <QuestionInput
                                    key={question.id}
                                    question={question}
                                    id={`q-${question.id}`}
                                    value={details.data.answers.order[question.id]}
                                    error={errors[`answers.order.${question.id}`]}
                                    onChange={(value) => setAnswer('order', question.id, value)}
                                />
                            ))}

                            {askAttendees && (
                                <fieldset className="grid gap-4">
                                    <legend className="mb-1 font-semibold">{t('Attendees')}</legend>
                                    {event.requires_id_check && <p className="text-sm text-muted-foreground">{t('Each name must match a photo ID; staff check it at the gate.')}</p>}
                                    {details.data.attendees.map((name, index) => (
                                        <Card key={index} className="grid gap-4 p-4">
                                            <p className="text-sm font-medium text-muted-foreground">{t('Ticket :number', { number: index + 1 })}</p>
                                            <Field
                                                label={event.requires_attendee_names ? t('Attendee name') : `${t('Attendee name')} (${t('optional')})`}
                                                htmlFor={`attendee-${index}`}
                                                error={errors[`attendees.${index}`]}
                                            >
                                                <Input
                                                    id={`attendee-${index}`}
                                                    required={event.requires_attendee_names}
                                                    value={name}
                                                    onChange={(e) => details.setData('attendees', details.data.attendees.map((value, position) => (position === index ? e.target.value : value)))}
                                                />
                                            </Field>
                                            {attendeeQuestions.map((question) => (
                                                <QuestionInput
                                                    key={question.id}
                                                    question={question}
                                                    id={`q-${index}-${question.id}`}
                                                    value={details.data.answers.attendees[index]?.[question.id]}
                                                    error={errors[`answers.attendees.${index}.${question.id}`]}
                                                    onChange={(value) => setAnswer(index, question.id, value)}
                                                />
                                            ))}
                                        </Card>
                                    ))}
                                </fieldset>
                            )}

                            <Button type="submit" size="lg" className="w-full sm:w-auto" disabled={details.processing}>
                                {t('Continue')}
                            </Button>
                            <p className="text-xs text-muted-foreground">{t('No account needed. You can find your tickets later with your phone number.')}</p>
                        </form>
                    )}

                    {step > 0 && (
                        <div className="mt-8 flex items-start justify-between gap-4 rounded-xl border p-4 text-sm">
                            <div className="min-w-0">
                                <p className="font-semibold">{order.buyer.name}</p>
                                <p className="truncate text-muted-foreground">
                                    {order.buyer.phone} · {order.buyer.email}
                                </p>
                            </div>
                            <Button variant="ghost" size="sm" onClick={() => setEditingDetails(true)}>
                                {t('Edit')}
                            </Button>
                        </div>
                    )}

                    {step === 1 && (
                        <form onSubmit={verifyCode} className="mt-6 grid max-w-sm gap-5">
                            <p className="text-sm text-muted-foreground">{t('This event asks buyers to confirm their mobile number to keep tickets fair.')}</p>
                            {codeSent || otp.errors.code ? (
                                <>
                                    <Field label={t('Enter the 6-digit code')} htmlFor="otp" hint={t('Sent by SMS to :phone', { phone: order.buyer.phone ?? '' })} error={otp.errors.code}>
                                        <Input
                                            id="otp"
                                            required
                                            inputMode="numeric"
                                            autoComplete="one-time-code"
                                            pattern="[0-9]{6}"
                                            maxLength={6}
                                            className="h-14 text-center text-2xl font-semibold tracking-[0.5em]"
                                            value={otp.data.code}
                                            onChange={(e) => otp.setData('code', e.target.value.replace(/\D/g, ''))}
                                        />
                                    </Field>
                                    <div className="flex flex-wrap gap-3">
                                        <Button type="submit" size="lg" disabled={otp.processing}>
                                            {t('Verify')}
                                        </Button>
                                        <Button type="button" variant="ghost" size="lg" onClick={sendCode}>
                                            {t('Send again')}
                                        </Button>
                                    </div>
                                </>
                            ) : (
                                <Button type="button" size="lg" onClick={sendCode}>
                                    {t('Send code')}
                                </Button>
                            )}
                        </form>
                    )}

                    {step === 2 && (
                        <div className="mt-6">
                            {turnstileSiteKey && (
                                <div className="mb-4">
                                    <TurnstileWidget siteKey={turnstileSiteKey} onToken={setBotToken} />
                                    {botError && (
                                        <p role="alert" className="mt-2 text-sm text-destructive">
                                            {botError}
                                        </p>
                                    )}
                                </div>
                            )}
                            {order.total > 0 ? (
                                <>
                                    <fieldset>
                                        <legend className="font-semibold">{t('How would you like to pay?')}</legend>
                                        <div className="mt-4 grid gap-3">
                                            {methods.map(({ id, label, hint, icon: Icon }) => (
                                                <label
                                                    key={id}
                                                    className={cn(
                                                        'flex cursor-pointer items-center gap-4 rounded-xl border p-4 transition-colors',
                                                        gateway === id ? 'border-primary bg-accent/50 ring-1 ring-primary' : 'hover:border-foreground/30',
                                                    )}
                                                >
                                                    <input type="radio" name="gateway" value={id} checked={gateway === id} onChange={() => setGateway(id)} className="sr-only" />
                                                    <span className="grid size-10 place-items-center rounded-lg bg-muted">
                                                        <Icon className="size-5" aria-hidden />
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block font-semibold">{label}</span>
                                                        <span className="block text-sm text-muted-foreground">{hint}</span>
                                                    </span>
                                                    <span className={cn('size-5 rounded-full border-2', gateway === id ? 'border-[6px] border-primary' : 'border-input')} aria-hidden />
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                    {sandbox && (
                                        <p className="mt-4 flex items-center gap-2 rounded-lg bg-muted px-3 py-2 text-xs text-muted-foreground">
                                            <FlaskConical className="size-4" aria-hidden /> {t('Test mode: no real money moves. You will choose to pay or cancel on a test page.')}
                                        </p>
                                    )}
                                    <Button size="lg" className="mt-6 w-full" onClick={pay} disabled={paying || waitingForBotCheck}>
                                        <Lock /> {paying ? t('Redirecting to payment…') : t('Pay :amount', { amount: formatMoney(order.total, { locale }) })}
                                    </Button>
                                    <p className="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted-foreground">
                                        <ShieldCheck className="size-3.5" aria-hidden /> {t('You pay on the secure page of your bank or wallet. We never see your PIN or card number.')}
                                    </p>
                                </>
                            ) : (
                                <Button size="lg" className="w-full" onClick={pay} disabled={paying || waitingForBotCheck}>
                                    {t('Get my free tickets')}
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                <aside className="lg:sticky lg:top-24 lg:self-start">
                    <Card className="p-5">
                        <h2 className="font-semibold">{event.title}</h2>
                        {event.starts_at && (
                            <p className="mt-1 text-sm text-muted-foreground">
                                {formatDateRange(event.starts_at, event.ends_at, locale)}
                                {event.is_online ? ` · ${t('Online event')}` : event.venue ? ` · ${event.venue}` : ''}
                            </p>
                        )}
                        <Separator className="my-4" />
                        <ul className="space-y-2 text-sm">
                            {order.lines.map((line) => (
                                <li key={line.id} className="flex justify-between gap-4">
                                    <span>
                                        {line.quantity} × {line.name}
                                        {line.seat && <span className="text-muted-foreground"> · {line.seat}</span>}
                                    </span>
                                    <span className="tabular-nums">{formatMoney(line.unit_price * line.quantity, { locale })}</span>
                                </li>
                            ))}
                            {order.discount > 0 && (
                                <li>
                                    <div className="flex justify-between gap-4 text-success">
                                        <span>
                                            {t('Promo')} {order.promo_code}
                                        </span>
                                        <span className="tabular-nums">−{formatMoney(order.discount, { locale })}</span>
                                    </div>
                                    <DiscountDetails order={order} />
                                </li>
                            )}
                            {order.fees > 0 && (
                                <li className="flex justify-between gap-4 text-muted-foreground">
                                    <span>{t('Service & payment fees')}</span>
                                    <span className="tabular-nums">{formatMoney(order.fees, { locale })}</span>
                                </li>
                            )}
                        </ul>
                        <Separator className="my-4" />
                        <div className="flex items-baseline justify-between">
                            <span className="font-semibold">{t('Total')}</span>
                            <span className="text-xl font-bold tabular-nums">{order.total === 0 ? t('Free') : formatMoney(order.total, { locale })}</span>
                        </div>
                        <p className="mt-2 text-xs text-muted-foreground">{order.has_vat ? t('Includes VAT. No other charges.') : t('No other charges.')}</p>

                        <Separator className="my-4" />
                        {order.promo_code ? (
                            <div className="flex items-center justify-between gap-2 text-sm">
                                <span className="flex items-center gap-1.5 font-medium">
                                    <Tag className="size-4 text-success" aria-hidden /> {order.promo_code}
                                </span>
                                <Button variant="ghost" size="sm" onClick={() => router.delete(route('checkout.promo.destroy', order.ulid), { preserveScroll: true })}>
                                    <X /> {t('Remove')}
                                </Button>
                            </div>
                        ) : (
                            <form onSubmit={applyPromo} className="grid gap-2">
                                <label htmlFor="promo" className="text-sm font-medium">
                                    {t('Promo code')}
                                </label>
                                <div className="flex gap-2">
                                    <Input id="promo" value={promo.data.code} onChange={(e) => promo.setData('code', e.target.value.toUpperCase())} className="uppercase" autoComplete="off" />
                                    <Button type="submit" variant="outline" disabled={promo.processing || promo.data.code.trim() === ''}>
                                        {t('Apply')}
                                    </Button>
                                </div>
                                {promo.errors.code && <p className="text-sm text-destructive">{promo.errors.code}</p>}
                            </form>
                        )}
                    </Card>
                    <p className="mt-3 text-center text-xs text-muted-foreground">
                        {t('Order :reference', { reference: order.reference })} ·{' '}
                        <Link href={route('events.show', event.slug)} className="hover:underline">
                            {t('Event page')}
                        </Link>
                    </p>
                </aside>
            </div>
        </>
    );
}

CheckoutShow.layout = (page: ReactNode) => <PublicLayout hideBottomNav>{page}</PublicLayout>;
