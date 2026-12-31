import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { ConfirmDialog, Empty, Ltr, Pagination, UnitName } from '@/components/ui';
import type { Options } from '@/components/records';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type Unit } from '@/lib/app';

type Person = {
    id: number; full_name: string; full_name_latin: string | null; father_name: string | null; gender: string | null; date_of_birth: string | null; area: string | null; address: string | null;
    city: Unit | null; created_at: string; contacts: string[]; records: { kind: string; status: string; title: string | null; department_id: number | null; branch_id: number | null }[];
};
type Pair = { id: number; reason: string; people: [Person, Person] };

export default function Index({ pairs, options }: { pairs: Paginated<Pair>; options: Options }) {
    const { t, day } = useApp();
    const [merging, setMerging] = useState<{ pair: Pair; keep: Person } | null>(null);
    const [busy, setBusy] = useState(false);
    const send = (path: string, data = {}) => {
        setBusy(true);
        router.post(path, data, { preserveScroll: true, onFinish: () => { setBusy(false); setMerging(null); } });
    };
    const unit = (list: Unit[], id: number | null) => {
        const found = list.find((u) => u.id === id);

        return found && <> · <UnitName unit={found} /></>;
    };
    const lines: [string, (p: Person) => ReactNode][] = [
        [t.latinName, (p) => p.full_name_latin && <Ltr>{p.full_name_latin}</Ltr>],
        [t.fatherName, (p) => p.father_name && <bdi>{p.father_name}</bdi>],
        [t.gender, (p) => p.gender && t.genders[p.gender]],
        [t.dateOfBirth, (p) => p.date_of_birth && day(p.date_of_birth)],
        [t.contacts, (p) => p.contacts.map((c) => <div key={c}><Ltr>{c}</Ltr></div>)],
        [t.city, (p) => p.city && <UnitName unit={p.city} />],
        [t.address, (p) => <bdi>{[p.area, p.address].filter(Boolean).join(', ')}</bdi>],
        [t.records, (p) => p.records.map((r, i) => <div key={i}>{t.categories[r.kind]} ({t.statuses[r.status] ?? t.movedAway}){r.title && <> · <bdi>{r.title}</bdi></>}{unit(options.departments, r.department_id)}{unit(options.branches, r.branch_id)}</div>)],
        [t.addedOn, (p) => day(p.created_at)],
    ];

    return (
        <AppLayout title={t.duplicates} actions={<button type="button" className="btn" disabled={busy} onClick={() => send('/duplicates/scan')}>{busy ? t.working : t.scanDuplicates}</button>}>
            <p>{t.duplicatesHelp}</p>
            {pairs.data.length === 0 && <div className="card"><Empty>{t.noDuplicates}</Empty></div>}
            {pairs.data.map((pair) => (
                <section key={pair.id} className="card overflow-hidden" aria-label={t.matchReasons[pair.reason]}>
                    <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                        <span className="badge">{t.matchReasons[pair.reason]}</span>
                        <button type="button" className="btn btn-outline" disabled={busy} onClick={() => send(`/duplicates/${pair.id}/dismiss`)}>{t.notSame}</button>
                    </div>
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th><span className="sr-only">{t.contents}</span></th>{pair.people.map((p) => <th key={p.id} className="w-[42%]"><Link className="link" href={`/people/${p.id}`}><bdi>{p.full_name}</bdi></Link> <span className="muted">#{p.id}</span></th>)}</tr></thead>
                            <tbody>
                                {lines.map(([label, value]) => <tr key={label}><td className="muted">{label}</td>{pair.people.map((p) => <td key={p.id}>{value(p)}</td>)}</tr>)}
                                <tr><td />{pair.people.map((p) => <td key={p.id}><button type="button" className="btn btn-outline" onClick={() => setMerging({ pair, keep: p })}>{t.keepThis}</button></td>)}</tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            ))}
            {pairs.last_page > 1 && <div className="card"><Pagination page={pairs} /></div>}
            <ConfirmDialog open={!!merging} title={t.mergeTitle} text={`${merging?.keep.full_name ?? ''} #${merging?.keep.id ?? ''}: ${t.mergeText}`} busy={busy} onClose={() => setMerging(null)}
                onConfirm={() => send(`/duplicates/${merging!.pair.id}/merge`, { keep: merging!.keep.id })} />
        </AppLayout>
    );
}
