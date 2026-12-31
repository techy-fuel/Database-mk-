import { router } from '@inertiajs/react';
import { useState } from 'react';
import { FigureTable, type Table } from '@/components/figures';
import type { Values } from '@/components/records';
import { Field } from '@/components/ui';
import { useApp } from '@/lib/app';
import { ReportPage } from './shared';

export default function Campaigns({ tables, filters, counted_at }: { tables: Table[]; filters: Values; counted_at: string }) {
    const { t, day } = useApp();
    const [from, setFrom] = useState(filters.from ?? '');
    const [to, setTo] = useState(filters.to ?? '');
    const show = (f: Values) => router.get('/reports/campaigns', Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });

    return (
        <ReportPage title={t.campaignReport} path="/reports/campaigns" filters={filters} counted={counted_at}
            summary={filters.from || filters.to ? <>{t.campaignsStarted}: {filters.from ? day(filters.from) : '…'} – {filters.to ? day(filters.to) : '…'}</> : t.allTime}>
            <form className="card flex flex-wrap items-end gap-4 p-4 print:hidden" onSubmit={(e) => { e.preventDefault(); show({ from, to }); }}>
                <Field label={t.from} type="date" value={from} max={to || undefined} onChange={(e) => setFrom(e.target.value)} />
                <Field label={t.until} type="date" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} />
                <button className="btn">{t.apply}</button>
                {(filters.from || filters.to) && <button type="button" className="btn btn-outline" onClick={() => { setFrom(''); setTo(''); show({}); }}>{t.clear}</button>}
            </form>
            {tables.map((table) => (table.rows.length > 0 || table.key === 'campaign_live') && <FigureTable key={table.key} table={table} note={table.key === 'campaign_live' ? t.deliveryNote : undefined} />)}
        </ReportPage>
    );
}
