import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { today } from '@/components/records';
import { Card, Field, Ltr, Modal, Select, Submit } from '@/components/ui';
import { useApp } from '@/lib/app';

type Contact = { id: number; channel: string; address: string; blocked: boolean; institutional: string | null; promotional: string | null };
export type MessagingData = {
    contacts: Contact[];
    history: { id: number; channel: string; purpose: string; status: string; source: string | null; given_by: string; address: string | null; by: string | null; on: string | null }[];
    messages: { id: number; campaign: string; channel: string; status: string; on: string }[];
    minor: boolean; age: number;
};

export default function Messaging({ url, data, manageable }: { url: string; data: MessagingData; manageable: boolean }) {
    const { t, day } = useApp();
    const [open, setOpen] = useState(false);
    const state = (value: string | null) => <span className={`badge ${value === 'granted' ? '' : 'badge-off'}`}>{value ? t.consentStatuses[value] : t.notAsked}</span>;

    return (
        <Card title={t.messagesConsent}>
            {data.minor && <p className="notice mb-3">{t.minorNote.replace(':age', String(data.age))}</p>}
            {data.contacts.length === 0 ? <p className="muted">{t.noUsableContact}</p> : (
                <ul className="divide-y divide-[var(--color-border)]">
                    {data.contacts.map((c) => (
                        <li key={c.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-2">
                            <span><Ltr>{c.address}</Ltr> <span className="muted">· {t.channelNames[c.channel]}</span></span>
                            {c.blocked ? <span className="badge badge-off">{t.blockedAll}</span> : <><span>{t.purposes.institutional}: {state(c.institutional)}</span><span>{t.purposes.promotional}: {state(c.promotional)}</span></>}
                        </li>
                    ))}
                </ul>
            )}
            {manageable && data.contacts.length > 0 && <button type="button" className="btn btn-outline mt-3" onClick={() => setOpen(true)}>{t.recordConsent}</button>}
            {data.history.length > 0 && (
                <details className="mt-4">
                    <summary className="link cursor-pointer">{t.consentHistory} ({data.history.length})</summary>
                    <ul className="mt-2 divide-y divide-[var(--color-border)]">
                        {data.history.map((h) => (
                            <li key={h.id} className="py-2">{t.consentStatuses[h.status]} · {t.purposes[h.purpose]} · <Ltr>{h.address ?? t.channelNames[h.channel]}</Ltr>
                                <span className="muted"> · {h.on ? day(h.on) : t.noDate} · {t.givenByNames[h.given_by]} · <bdi>{h.source?.startsWith('import:') ? `${t.fromFile} #${h.source.slice(7)}` : t.consentSources[h.source ?? ''] ?? h.source}</bdi>{h.by && <> · <bdi>{h.by}</bdi></>}</span></li>
                        ))}
                    </ul>
                </details>
            )}
            {data.messages.length > 0 && (
                <details className="mt-3">
                    <summary className="link cursor-pointer">{t.messagesSent} ({data.messages.length})</summary>
                    <ul className="mt-2 divide-y divide-[var(--color-border)]">
                        {data.messages.map((m) => <li key={m.id} className="flex flex-wrap items-center gap-x-4 py-2"><bdi>{m.campaign}</bdi><span className="muted">{t.channelNames[m.channel]} · {day(m.on)}</span><span className="badge badge-off">{t.messageStatuses[m.status]}</span></li>)}
                    </ul>
                </details>
            )}
            {open && <Dialog url={`${url}/consents`} data={data} onClose={() => setOpen(false)} />}
        </Card>
    );
}

function Dialog({ url, data: { contacts, minor }, onClose }: { url: string; data: MessagingData; onClose: () => void }) {
    const { t } = useApp();
    const form = useForm<{ contact_id: string; purposes: string[]; status: string; given_by: string; source: string; date: string }>({
        contact_id: String(contacts[0].id), purposes: [], status: 'granted', given_by: minor ? 'guardian' : 'self', source: '', date: today(),
    });
    const { data, setData, errors } = form;
    const names = (values: Record<string, string>) => Object.entries(values).map(([k, v]) => <option key={k} value={k}>{v}</option>);

    return (
        <Modal title={t.recordConsent} onClose={onClose}>
            <form onSubmit={(e) => { e.preventDefault(); form.post(url, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 md:grid-cols-2">
                    <Select label={t.contactValue} value={data.contact_id} error={errors.contact_id} onChange={(e) => setData('contact_id', e.target.value)}>{contacts.map((c) => <option key={c.id} value={c.id}>{c.address} · {t.channelNames[c.channel]}</option>)}</Select>
                    <Select label={t.answer} value={data.status} error={errors.status} onChange={(e) => setData('status', e.target.value)}>{names(t.consentStatuses)}</Select>
                    <fieldset className="md:col-span-2">
                        <legend className="mb-1">{t.toWhat}</legend>
                        {Object.entries(t.purposes).map(([k, v]) => (
                            <label key={k} className="flex items-start gap-2 py-1"><input type="checkbox" className="mt-1.5" checked={data.purposes.includes(k)} onChange={(e) => setData('purposes', e.target.checked ? [...data.purposes, k] : data.purposes.filter((p) => p !== k))} /><span>{v} <span className="muted">({t.purposeExamples[k]})</span></span></label>
                        ))}
                        {errors.purposes && <p role="alert" className="text-[var(--color-error)]">{errors.purposes}</p>}
                    </fieldset>
                    <Select label={t.whoAnswered} value={data.given_by} error={errors.given_by} onChange={(e) => setData('given_by', e.target.value)}>{names(t.givenByNames)}</Select>
                    <Field label={t.date} type="date" required max={today()} value={data.date} error={errors.date} onChange={(e) => setData('date', e.target.value)} />
                    <div className="md:col-span-2"><Field label={t.howAsked} required dir="auto" maxLength={255} help={t.consentSourceHelp} value={data.source} error={errors.source} onChange={(e) => setData('source', e.target.value)} /></div>
                </div>
                <div className="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={form.processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
