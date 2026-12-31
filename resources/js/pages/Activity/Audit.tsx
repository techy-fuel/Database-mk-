import { router } from '@inertiajs/react';
import { Empty, Ltr, Pagination, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';

type Values = Record<string, unknown> | null;
type Entry = { id: number; user: string | null; action: string; subject: string | null; old: Values; new: Values; hidden: boolean; ip: string | null; at: string };

export default function Audit({ entries, actions, filters }: { entries: Paginated<Entry>; actions: string[]; filters: { action?: string } }) {
    const { t, date } = useApp();

    return (
        <AppLayout title={t.audit}>
            <div className="card max-w-sm p-4">
                <Select label={t.action} value={filters.action ?? ''} onChange={(e) => router.get('/activity/audit', e.target.value ? { action: e.target.value } : {})}>
                    <option value="">{t.allActions}</option>
                    {actions.map((a) => <option key={a} value={a}>{t.actions[a] ?? a}</option>)}
                </Select>
            </div>
            <section className="card overflow-hidden">
                {entries.data.length === 0 ? <Empty>{t.noEntries}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.when}</th><th>{t.who}</th><th>{t.action}</th><th>{t.subject}</th><th>{t.changes}</th></tr></thead>
                            <tbody>{entries.data.map((e) => (
                                <tr key={e.id}>
                                    <td className="whitespace-nowrap">{date(e.at)}<br /><span className="muted"><Ltr>{e.ip}</Ltr></span></td>
                                    <td><bdi>{e.user ?? t.system_}</bdi></td>
                                    <td>{t.actions[e.action] ?? e.action}</td>
                                    <td><Ltr>{e.subject}</Ltr></td>
                                    <td><Changes entry={e} /></td>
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

function Changes({ entry }: { entry: Entry }) {
    const { t } = useApp();
    const show = (v: unknown) => (v === undefined ? '—' : typeof v === 'string' ? v : JSON.stringify(v));
    const keys = Object.keys({ ...entry.old, ...entry.new }).filter((k) => show(entry.old?.[k]) !== show(entry.new?.[k]));
    if (entry.hidden) return <span className="muted">{t.changesHidden}</span>;
    if (keys.length === 0) return <>—</>;

    return (
        <details>
            <summary className="link cursor-pointer">{keys.length}</summary>
            <dl dir="ltr" className="mt-1 text-start text-sm">
                {keys.map((k) => (
                    <div key={k} className="mb-1">
                        <dt className="font-semibold">{k}</dt>
                        {entry.old && <dd>{t.before}: <bdi>{show(entry.old[k])}</bdi></dd>}
                        <dd>{t.after}: <bdi>{show(entry.new?.[k])}</bdi></dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}
