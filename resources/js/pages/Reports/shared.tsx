import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';
import type { Values } from '@/components/records';

/** The page is also the printed report: menus and buttons disappear on paper. */
export function ReportPage({ title, path, filters, counted, summary, children }: { title: string; path: string; filters: Values; counted: string; summary: ReactNode; children: ReactNode }) {
    const { t, can, date } = useApp();
    const { url } = usePage();
    const query = new URLSearchParams(Object.entries(filters).map(([k, v]) => [k, String(v)])).toString();
    const tabs: [string, string, boolean][] = [['/reports/people', t.peopleReport, can('people.view') && can('reports.view')], ['/reports/campaigns', t.campaignReport, can('campaigns.manage')]];
    const shown = tabs.filter(([, , show]) => show);

    return (
        <AppLayout title={title} actions={(
            <div className="flex flex-wrap gap-2 print:hidden">
                <a className="btn btn-outline" href={`${path}/export${query && `?${query}`}`}>{t.downloadExcel}</a>
                <button type="button" className="btn" onClick={() => window.print()}>{t.printPdf}</button>
            </div>
        )}>
            {shown.length > 1 && (
                <nav aria-label={t.reports} className="flex flex-wrap gap-2 print:hidden">
                    {shown.map(([href, label]) => <Link key={href} href={href} className={`btn ${url.startsWith(href) ? '' : 'btn-outline'}`} aria-current={url.startsWith(href) ? 'page' : undefined}>{label}</Link>)}
                </nav>
            )}
            <p className="muted">{summary} · {t.countedOn}: {date(counted)}</p>
            {children}
        </AppLayout>
    );
}
