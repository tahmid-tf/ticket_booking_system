import { Download } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import { useTrans } from '@/hooks/use-trans';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';

export interface CalculationSection {
    title: string;
    note: string | null;
    rows: { label: string; amount: number; formulas: string[]; note: string | null; kind: 'line' | 'total' }[];
}

/** Every amount with the sum behind it. Deductions show a minus sign. The PDF link needs the event on the Payouts page. */
export function PayoutCalculation({ sections, pdfFor }: { sections: CalculationSection[]; pdfFor?: string }) {
    const { t, locale } = useTrans();

    return (
        <div className="grid max-w-3xl gap-6 text-sm">
            {sections.map((section, index) => (
                <section key={section.title}>
                    <h4 className="font-semibold">{section.title}</h4>
                    {section.note && <p className="text-xs text-muted-foreground">{section.note}</p>}
                    <dl className="mt-1 divide-y">
                        {section.rows.map((row, rowIndex) => (
                            <div
                                key={rowIndex}
                                className={cn('flex items-start justify-between gap-4 py-2.5', row.kind === 'total' && 'font-semibold', row.kind === 'total' && index === sections.length - 1 && 'text-base')}
                            >
                                <dt className="min-w-0">
                                    {row.label}
                                    {row.formulas.map((formula) => (
                                        <span key={formula} className="mt-0.5 block text-sm font-normal text-muted-foreground tabular-nums">
                                            {formula}
                                        </span>
                                    ))}
                                    {row.note && <span className="mt-0.5 block text-xs font-normal text-muted-foreground">{row.note}</span>}
                                </dt>
                                <dd className="shrink-0 tabular-nums">
                                    {row.amount < 0 && '−'}
                                    {formatMoney(Math.abs(row.amount), { locale })}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            ))}
            {pdfFor && (
                <div>
                    <a href={route('organizer.payouts.calculation', pdfFor)} className={buttonVariants({ variant: 'outline' })}>
                        <Download /> {t('Download PDF')}
                    </a>
                </div>
            )}
        </div>
    );
}
