import { Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, ConfirmDialog, Empty, Field, Ltr, Modal, Pagination, Submit } from '@/components/ui';
import type { Values } from '@/components/records';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type SharedProps, type Unit } from '@/lib/app';
import Mapping, { type ImportOptions, type MappingData } from './Mapping';

type Match = { id: number; full_name: string; full_name_latin: string | null; father_name: string | null; date_of_birth: string | null; contacts: string[]; reason: string; changeable: boolean };
type Row = {
    id: number; row_number: number; status: string; resolution: string | null; match_person_id: number | null; person_id: number | null;
    mapped: Values; errors: string[]; notes: string[] | null; rows: { row: number; reason: string }[]; people: Match[]; hidden: number;
};
type Props = {
    batch: { id: number; original_name: string; status: string; options: ImportOptions; error: string | null; created_at: string; approved_at: string | null; uploader: string; approver: string | null; stalled: boolean };
    counts: Record<string, number>;
    before: { id: number; original_name: string; created_at: string } | null;
    can: { remap: boolean; edit: boolean; approve: boolean; discard: boolean };
    mapping: MappingData | null;
    rows: Paginated<Row> | null;
    status: string | null;
    fields: Unit[];
};

/** In the order of the spreadsheet's columns. */
const fieldNames = (columns: (string | null)[] | undefined, mapped: Values) => [...new Set([...(columns ?? []).filter((c): c is string => !!c), ...Object.keys(mapped)])];

const statuses = ['ready', 'duplicate', 'invalid', 'skipped', 'imported', 'updated'];

export default function Show({ batch, counts, before, can, mapping, rows, status, fields }: Props) {
    const { t, date, unitName } = useApp();
    const { errors } = usePage<SharedProps>().props;
    const [dialog, setDialog] = useState<'approve' | 'discard' | null>(null);
    const [editing, setEditing] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const url = `/imports/${batch.id}`;
    const running = batch.status === 'checking' || batch.status === 'importing';
    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    const label = (field: string) => {
        const custom = field.startsWith('custom_') && fields.find((f) => `custom_${f.id}` === field);

        return custom ? unitName(custom) : t.importFields[field] ?? field;
    };

    const { start, stop } = usePoll(2500, {}, { autoStart: false });
    useEffect(() => {
        if (running) start();
        else stop();

        return stop;
    }, [running]);

    const send = (method: 'post' | 'delete', path: string) => {
        setBusy(true);
        router[method](path, {}, { onFinish: () => { setBusy(false); setDialog(null); } });
    };
    const decide = (row: Row, resolution: string | null, person_id?: number) => router.put(`${url}/rows/${row.id}/decision`, { resolution, person_id: person_id ?? null }, { preserveScroll: true, preserveState: true });

    return (
        <AppLayout title={t.imports} actions={<Link href="/imports" className="btn btn-outline">{t.back}</Link>}>
            <Card>
                <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                    <strong><bdi>{batch.original_name}</bdi></strong>
                    <span className="badge">{t.importStatuses[batch.status]}</span>
                    <span className="muted">{t.uploadedBy}: <bdi>{batch.uploader}</bdi>, {date(batch.created_at)}</span>
                    {batch.approver && <span className="muted">{t.approvedBy}: <bdi>{batch.approver}</bdi>, {date(batch.approved_at)}</span>}
                </div>
                {before && !total && <p className="notice notice-warning mt-3">{t.sameFile} <Link className="link" href={`/imports/${before.id}`}>{date(before.created_at)}</Link></p>}
                {running && <p role="status" className="notice notice-warning mt-3">{t.working}{total > 0 && <> <strong>{batch.status === 'importing' ? `${(counts.imported ?? 0) + (counts.updated ?? 0)} / ${total}` : total}</strong></>}</p>}
                {batch.stalled && <p role="alert" className="notice notice-error mt-3">{t.stalled}</p>}
                {batch.status === 'failed' && <p role="alert" className="notice notice-error mt-3">{batch.error ?? t.importFailed}</p>}
                {batch.status === 'submitted' && <p className="notice notice-warning mt-3">{t.waitingApproval}</p>}
                {(errors.resolution || errors.person_id) && <p role="alert" className="notice notice-error mt-3">{errors.resolution ?? errors.person_id}</p>}
                <div className="mt-4 flex flex-wrap gap-2 empty:hidden">
                    {can.edit && !mapping && (counts.ready ?? 0) > 0 && (can.approve
                        ? <button type="button" className="btn" onClick={() => setDialog('approve')}>{t.approveImport} ({counts.ready})</button>
                        : <button type="button" className="btn" disabled={busy} onClick={() => send('post', `${url}/submit`)}>{t.submitImport} ({counts.ready})</button>)}
                    {can.remap && !mapping && <Link className="btn btn-outline" href={`${url}?mapping=1`}>{t.changeMapping}</Link>}
                    {!running && !mapping && total > (counts.imported ?? 0) + (counts.updated ?? 0) && <a className="btn btn-outline" href={`${url}/report`}>{t.downloadReport}</a>}
                    {can.discard && <button type="button" className="btn btn-outline" onClick={() => setDialog('discard')}>{t.discard}</button>}
                </div>
            </Card>

            {mapping && <Mapping key={`${mapping.kind}-${mapping.sheet}-${mapping.header_row}`} id={batch.id} mapping={mapping} saved={batch.options} label={label} />}

            {rows && (
                <section className="card overflow-hidden">
                    <nav aria-label={t.status} className="flex flex-wrap gap-2 p-4">
                        {[null, ...statuses.filter((s) => counts[s])].map((s) => (
                            <Link key={s ?? 'all'} href={s ? `${url}?status=${s}` : url} preserveScroll aria-current={status === s ? 'page' : undefined} className={`btn ${status === s ? '' : 'btn-outline'}`}>
                                {s ? t.rowStatuses[s] : t.allRows} ({s ? counts[s] : total})
                            </Link>
                        ))}
                    </nav>
                    {!!batch.options?.empty_rows && <p className="muted px-4 pb-3">{t.emptyRows}: {batch.options.empty_rows}</p>}
                    {!!counts.duplicate && <p className="muted px-4 pb-3">{t.updateHelp}</p>}
                    {rows.data.length === 0 ? <Empty>{t.noRows}</Empty> : (
                        <div className="relative overflow-x-auto">
                            <table className="table">
                                <thead><tr><th>{t.rowNo}</th><th>{t.contents}</th><th>{t.whatNow}</th></tr></thead>
                                <tbody>{rows.data.map((r) => (
                                    <tr key={r.id}>
                                        <td>{r.row_number}</td>
                                        <td className="min-w-60">
                                            <strong><bdi>{r.mapped.full_name}</bdi></strong>
                                            {fieldNames(batch.options?.columns, r.mapped).filter((k) => k !== 'full_name' && r.mapped[k]).map((k) => <div key={k} className="muted">{label(k)}: <bdi>{r.mapped[k]}</bdi></div>)}
                                        </td>
                                        <td className="min-w-72 space-y-2">
                                            <span className={`badge ${r.status === 'skipped' ? 'badge-off' : ''}`}>{t.rowStatuses[r.status]}</span>
                                            {r.errors.map((e, i) => <p key={i} className="text-[var(--color-error)]">{e}</p>)}
                                            {r.notes?.map((n, i) => <p key={i} className="muted">{n}</p>)}
                                            {r.person_id && <p><Link className="link" href={`/people/${r.person_id}`}>{t.openPerson}</Link></p>}
                                            {!r.person_id && !r.resolution && r.rows.map((m) => <p key={m.row}>{t.similarRow} <strong>{m.row}</strong> <span className="muted">({t.matchReasons[m.reason]})</span></p>)}
                                            {!r.person_id && !r.resolution && r.people.map((m) => (
                                                <div key={m.id} className="rounded-[var(--radius-md)] border border-[var(--color-border)] p-3">
                                                    <p className="muted">{t.matchReasons[m.reason]}</p>
                                                    <p><Link className="link" href={`/people/${m.id}`}><bdi>{m.full_name}</bdi></Link>{m.father_name && <> · <bdi>{m.father_name}</bdi></>}{m.date_of_birth && <> · <Ltr>{m.date_of_birth}</Ltr></>}</p>
                                                    {m.contacts.map((c) => <p key={c} className="muted"><Ltr>{c}</Ltr></p>)}
                                                    {can.edit && r.status === 'duplicate' && m.changeable && m.reason !== 'family' && <button type="button" className="btn btn-outline mt-2" onClick={() => decide(r, 'update', m.id)}>{t.updatePerson}</button>}
                                                </div>
                                            ))}
                                            {!r.person_id && r.hidden > 0 && <p>{t.hiddenMatch}</p>}
                                            {r.resolution === 'create' && r.status === 'ready' && <p>{t.decidedCreate}</p>}
                                            {r.resolution === 'update' && r.status === 'ready' && <p>{t.decidedUpdate}: <bdi>{r.people.find((m) => m.id === r.match_person_id)?.full_name}</bdi></p>}
                                            {can.edit && !['imported', 'updated'].includes(r.status) && (
                                                <div className="flex flex-wrap gap-x-4 gap-y-2">
                                                    {r.status === 'duplicate' && (r.hidden === 0 || can.approve) && <button type="button" className="link" onClick={() => decide(r, 'create')}>{t.addAsNew}</button>}
                                                    {r.status !== 'skipped' && <button type="button" className="link" onClick={() => setEditing(r)}>{t.correct}</button>}
                                                    {!r.resolution && <button type="button" className="link" onClick={() => decide(r, 'skip')}>{t.skipRow}</button>}
                                                    {r.resolution && <button type="button" className="link" onClick={() => decide(r, null)}>{t.undoDecision}</button>}
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </div>
                    )}
                    <Pagination page={rows} />
                </section>
            )}

            {editing && <Correction url={url} row={editing} columns={batch.options?.columns ?? []} label={label} onClose={() => setEditing(null)} />}
            <ConfirmDialog open={dialog === 'approve'} title={t.approveImport} text={`${counts.ready ?? 0} ${t.approveText}`} busy={busy} onClose={() => setDialog(null)} onConfirm={() => send('post', `${url}/approve`)} />
            <ConfirmDialog open={dialog === 'discard'} title={t.discard} text={t.discardText} danger busy={busy} onClose={() => setDialog(null)} onConfirm={() => send('delete', url)} />
        </AppLayout>
    );
}

function Correction({ url, row, columns, label, onClose }: { url: string; row: Row; columns: (string | null)[]; label: (f: string) => string; onClose: () => void }) {
    const { t } = useApp();
    const names = fieldNames(columns, row.mapped);
    const { data, setData, put, processing } = useForm({ mapped: Object.fromEntries(names.map((n) => [n, row.mapped[n] ?? ''])) as Values });

    return (
        <Modal title={`${t.correct}: ${t.rowNo} ${row.row_number}`} onClose={onClose}>
            {row.errors.map((e, i) => <p key={i} className="mb-2 text-[var(--color-error)]">{e}</p>)}
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); put(`${url}/rows/${row.id}`, { preserveScroll: true, preserveState: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 sm:grid-cols-2">
                    {names.map((n) => <Field key={n} label={label(n)} dir="auto" value={data.mapped[n]} onChange={(e) => setData('mapped', { ...data.mapped, [n]: e.target.value })} />)}
                </div>
                <div className="flex justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
