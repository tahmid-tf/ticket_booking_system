import { Head } from '@inertiajs/react';
import { Inbox, Ticket, TrendingUp } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { EventCard, PriceTag } from '@/components/event-card';
import { TicketPass } from '@/components/ticket-pass';
import { Button } from '@/components/ui/button';
import { CountdownTimer, QuantityStepper, Stepper, Toggle } from '@/components/ui/controls';
import { Field, Input, NativeSelect } from '@/components/ui/input';
import { Dialog, DialogContent, DialogTrigger, Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/overlay';
import { Badge, Card, EmptyState, Skeleton, StatCard } from '@/components/ui/primitives';
import { EVENTS, toCard } from '@/data/mock';
import PublicLayout from '@/layouts/public-layout';

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="space-y-4">
            <h2 className="border-b pb-2 text-lg font-semibold">{title}</h2>
            {children}
        </section>
    );
}

const COLORS = ['background', 'foreground', 'card', 'primary', 'secondary', 'muted', 'accent', 'success', 'warning', 'destructive', 'border'];

/** Internal design reference; kept out of navigation. */
export default function Styleguide() {
    const [quantity, setQuantity] = useState(2);
    const [toggled, setToggled] = useState(true);

    return (
        <>
            <Head title="Styleguide" />

            <div className="mx-auto max-w-6xl space-y-12 px-4 py-10">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">Styleguide</h1>
                    <p className="mt-1 text-muted-foreground">Design tokens and components. Toggle dark mode and বাংলা from the header.</p>
                </div>

                <Section title="Colour tokens">
                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                        {COLORS.map((name) => (
                            <li key={name} className="overflow-hidden rounded-xl border">
                                <div className="h-16" style={{ background: `var(--${name})` }} />
                                <p className="px-3 py-2 font-mono text-xs">--{name}</p>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section title="Typography">
                    <div className="space-y-2">
                        <p className="text-5xl font-bold tracking-tight">Display 5xl</p>
                        <p className="text-3xl font-bold tracking-tight">Heading 3xl</p>
                        <p className="text-xl font-semibold">Title xl</p>
                        <p>Body: The price you see is the price you pay.</p>
                        <p className="font-bangla text-lg">বাংলা: আপনি যে দাম দেখছেন, সেটাই দেবেন।</p>
                        <p className="text-sm text-muted-foreground">Muted small text</p>
                    </div>
                </Section>

                <Section title="Buttons & badges">
                    <div className="flex flex-wrap gap-3">
                        <Button>Primary</Button>
                        <Button variant="secondary">Secondary</Button>
                        <Button variant="outline">Outline</Button>
                        <Button variant="ghost">Ghost</Button>
                        <Button variant="destructive">Destructive</Button>
                        <Button variant="link">Link</Button>
                        <Button disabled>Disabled</Button>
                        <Button size="sm">Small</Button>
                        <Button size="lg">
                            <Ticket /> Large
                        </Button>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Badge>Default</Badge>
                        <Badge variant="secondary">Secondary</Badge>
                        <Badge variant="outline">Outline</Badge>
                        <Badge variant="success">Paid</Badge>
                        <Badge variant="warning">Pending</Badge>
                        <Badge variant="destructive">Failed</Badge>
                        <Badge variant="accent">Accent</Badge>
                    </div>
                </Section>

                <Section title="Form controls">
                    <div className="grid max-w-xl gap-5">
                        <Field label="Full name" htmlFor="sg-name" hint="Shown on your ticket">
                            <Input id="sg-name" placeholder="Nusrat Jahan" />
                        </Field>
                        <Field label="Phone" htmlFor="sg-phone" error="Enter a valid Bangladeshi mobile number">
                            <Input id="sg-phone" aria-invalid defaultValue="0123" />
                        </Field>
                        <Field label="City" htmlFor="sg-city">
                            <NativeSelect id="sg-city">
                                <option>Dhaka</option>
                                <option>Chattogram</option>
                            </NativeSelect>
                        </Field>
                        <Field label="Event date" htmlFor="sg-date">
                            <Input id="sg-date" type="date" />
                        </Field>
                        <div className="flex items-center gap-6">
                            <QuantityStepper label="Tickets" value={quantity} onChange={setQuantity} max={6} />
                            <Toggle label="Buyer pays fees" checked={toggled} onChange={setToggled} />
                            <span className="text-sm">
                                Hold: <CountdownTimer seconds={600} />
                            </span>
                        </div>
                    </div>
                </Section>

                <Section title="Stepper & tabs">
                    <Stepper steps={['Details', 'Verify phone', 'Payment']} current={1} />
                    <Tabs defaultValue="one">
                        <TabsList>
                            <TabsTrigger value="one">Upcoming</TabsTrigger>
                            <TabsTrigger value="two">Past</TabsTrigger>
                        </TabsList>
                        <TabsContent value="one" className="mt-3 text-sm text-muted-foreground">
                            Upcoming tab content
                        </TabsContent>
                        <TabsContent value="two" className="mt-3 text-sm text-muted-foreground">
                            Past tab content
                        </TabsContent>
                    </Tabs>
                </Section>

                <Section title="Overlays & feedback">
                    <div className="flex flex-wrap gap-3">
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline">Dialog</Button>
                            </DialogTrigger>
                            <DialogContent title="Cancel order?" description="Your held tickets will be released.">
                                <Button variant="destructive">Cancel order</Button>
                            </DialogContent>
                        </Dialog>
                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="outline">Bottom sheet</Button>
                            </DialogTrigger>
                            <DialogContent title="Filters" side="bottom">
                                <p className="text-sm text-muted-foreground">Mobile-first sheet content.</p>
                            </DialogContent>
                        </Dialog>
                        <Button variant="outline" onClick={() => toast.success('Tickets sent by SMS')}>
                            Toast
                        </Button>
                    </div>
                </Section>

                <Section title="Data display">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <StatCard label="Sales today" value="৳48,500" delta={{ value: '+18% vs yesterday', positive: true }} icon={<TrendingUp />} />
                        <Card className="space-y-3 p-5">
                            <Skeleton className="h-4 w-1/2" />
                            <Skeleton className="h-8 w-3/4" />
                            <Skeleton className="h-3 w-1/3" />
                        </Card>
                        <Card className="p-5">
                            <PriceTag paisa={154000} /> · <PriceTag paisa={0} />
                        </Card>
                    </div>
                    <EmptyState icon={<Inbox />} title="No orders yet" body="Orders appear here as soon as someone buys a ticket." action={<Button size="sm">Share event</Button>} />
                </Section>

                <Section title="Event cards">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {EVENTS.slice(0, 4).map((event) => (
                            <EventCard key={event.id} event={toCard(event)} />
                        ))}
                    </div>
                </Section>

                <Section title="Ticket pass (QR + Code128)">
                    <TicketPass
                        ticket={{
                            ulid: '01jf8z3k9q4m2x7n5b6v8c0d1e',
                            code: 'T1.01jf8z3k9q4m2x7n5b6v8c0d1e.a9f3c2e1b7d40c55',
                            number: 'DN-01',
                            short_code: '482910375516',
                            status: 'valid',
                            event_cancelled: false,
                                event_slug: 'sample',
                            event_title: EVENTS[0].title,
                            starts_at: EVENTS[0].startsAt,
                            ends_at: null,
                            is_past: false,
                            venue: EVENTS[0].venue,
                            ticket_type: 'VIP',
                            holder: 'Nusrat Jahan',
                            seat: null,
                            gates: ['Gate 2'],
                            order_reference: 'XNFR625X',
                            checked_in_at: null,
                            rotation_key: null,
                            requires_id_check: false,
                            can_transfer: true,
                            transfer_blocked: null,
                            links: { view: '#', pdf: '#', apple: null, google: null },
                        }}
                    />
                </Section>
            </div>
        </>
    );
}

Styleguide.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
