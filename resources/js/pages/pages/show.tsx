import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useTrans } from '@/hooks/use-trans';
import PublicLayout from '@/layouts/public-layout';
import { formatEventDate } from '@/lib/dates';

interface Props {
    page: { title: string; html: string; updated_at: string };
}

/**
 * Display a published content page using the HTML the server generated from Markdown.
 */
export default function PageShow({ page }: Props) {
    const { t, locale } = useTrans();

    return (
        <>
            <Head title={page.title} />
            <article className="mx-auto max-w-3xl px-4 py-10 sm:py-16">
                <h1 className="text-3xl font-bold tracking-tight text-balance sm:text-4xl">{page.title}</h1>
                <p className="mt-2 text-sm text-muted-foreground">{t('Last updated :date', { date: formatEventDate(page.updated_at, locale) })}</p>
                {/* Rendered server-side from Markdown with raw HTML escaped. */}
                <div className="rich-text mt-8 text-base" dangerouslySetInnerHTML={{ __html: page.html }} />
            </article>
        </>
    );
}

PageShow.layout = (page: ReactNode) => <PublicLayout>{page}</PublicLayout>;
