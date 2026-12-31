import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { RecordDialog } from '@/components/records';
import { Empty, Field, Ltr, Modal, Pagination, Select, Submit } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';
import { Tabs } from './shared';

type Entry = { id: number; channel: string; address: string; reason: string | null; created_at: string; by: string | null };

export default function OptOuts({ entries, search }: { entries: Paginated<Entry>; search: string | null }) {
    const { t, date } = useApp();
    const [text, setText] = useState(search ?? '');
    const [adding, setAdding] = useState(false);
    const [lifting, setLifting] = useState<Entry | null>(null);

    return (
        <AppLayout title={t.optOuts} actions={<button type="button" className="btn" onClick={() => setAdding(true)}>{t.addOptOut}</button>}>
            <Tabs />
            <p className="muted">{t.optOutHelp}</p>
            <form role="search" className="card flex flex-wrap items-end gap-3 p-4" onSubmit={(e) => { e.preventDefault(); router.get('/messaging/opt-outs', text ? { search: text } : {}, { preserveState: true }); }}>
                <div className="min-w-0 flex-1"><Field label={t.contactValue} type="search" value={text} onChange={(e) => setText(e.target.value)} /></div>
                <button className="btn">{t.search}</button>
            </form>
            <section className="card overflow-hidden">
                {entries.data.length === 0 ? <Empty>{t.noOptOuts}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.contactValue}</th><th>{t.channel}</th><th>{t.howAsked}</th><th>{t.when}</th><th>{t.action}</th></tr></thead>
                            <tbody>{entries.data.map((e) => (
                                <tr key={e.id}>
                                    <td className="whitespace-nowrap"><Ltr>{e.address}</Ltr></td><td>{t.channelNames[e.channel]}</td>
                                    <td><bdi>{t.consentSources[e.reason ?? ''] ?? e.reason}</bdi>{e.by && <span className="muted"> · <bdi>{e.by}</bdi></span>}</td><td>{date(e.created_at)}</td>
                                    <td><button type="button" className="link" aria-label={`${t.lift}: ${e.address}`} onClick={() => setLifting(e)}>{t.lift}</button></td>
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                )}
                <Pagination page={entries} />
            </section>
            {adding && (
                <RecordDialog title={t.addOptOut} url="/messaging/opt-outs" initial={{ channel: 'whatsapp', address: '', reason: '' }} onClose={() => setAdding(false)}>
                    {({ data, set, errors }) => (
                        <>
                            <Select label={t.channel} value={data.channel} error={errors.channel} onChange={(e) => set({ channel: e.target.value })}>{Object.entries(t.channelNames).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                            <Field label={t.contactValue} required dir="ltr" value={data.address} error={errors.address} onChange={(e) => set({ address: e.target.value })} />
                            <div className="md:col-span-2"><Field label={t.howAsked} required dir="auto" maxLength={255} help={t.howAskedHelp} value={data.reason} error={errors.reason} onChange={(e) => set({ reason: e.target.value })} /></div>
                        </>
                    )}
                </RecordDialog>
            )}
            {lifting && <Lift entry={lifting} onClose={() => setLifting(null)} />}
        </AppLayout>
    );
}

function Lift({ entry, onClose }: { entry: Entry; onClose: () => void }) {
    const { t } = useApp();
    const form = useForm({ reason: '' });

    return (
        <Modal title={t.lift} onClose={onClose}>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.delete(`/messaging/opt-outs/${entry.id}`, { preserveScroll: true, onSuccess: onClose }); }}>
                <p><Ltr>{entry.address}</Ltr></p>
                <p className="notice notice-warning">! {t.liftText}</p>
                <Field label={t.liftReason} required dir="auto" maxLength={255} value={form.data.reason} error={form.errors.reason} onChange={(e) => form.setData('reason', e.target.value)} />
                <div className="flex flex-wrap justify-end gap-3"><button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button><Submit busy={form.processing}>{t.lift}</Submit></div>
            </form>
        </Modal>
    );
}
