import { router } from '@inertiajs/react';
import { Empty, Ltr, Pagination, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';

type Entry = { id: number; user: string | null; email: string | null; event: string; ip: string | null; at: string };

export default function SignIns({ entries, filters }: { entries: Paginated<Entry>; filters: { event?: string } }) {
    const { t, date } = useApp();

    return (
        <AppLayout title={t.signIns}>
            <div className="card max-w-sm p-4">
                <Select label={t.event} value={filters.event ?? ''} onChange={(e) => router.get('/activity/sign-ins', e.target.value ? { event: e.target.value } : {})}>
                    <option value="">{t.allEvents}</option>
                    {Object.entries(t.events).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                </Select>
            </div>
            <section className="card overflow-hidden">
                {entries.data.length === 0 ? <Empty>{t.noEntries}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.when}</th><th>{t.event}</th><th>{t.who}</th><th>{t.email}</th><th>{t.ip}</th></tr></thead>
                            <tbody>{entries.data.map((e) => (
                                <tr key={e.id}>
                                    <td className="whitespace-nowrap">{date(e.at)}</td>
                                    <td><span className={`badge ${e.event.startsWith('failed') ? 'badge-warn' : ''}`}>{t.events[e.event]}</span></td>
                                    <td><bdi>{e.user ?? '—'}</bdi></td>
                                    <td><Ltr>{e.email}</Ltr></td>
                                    <td><Ltr>{e.ip}</Ltr></td>
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                )}
                <Pagination page={entries} />
            </section>
        </AppLayout>
    );
}
