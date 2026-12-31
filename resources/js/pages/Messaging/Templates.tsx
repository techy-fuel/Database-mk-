import { router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Empty, Field, Modal, Pagination, Select, Submit } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type SharedProps } from '@/lib/app';
import { MessageText, Tabs, type Template } from './shared';

type Row = Template & { is_active: boolean; locked: boolean; provider_status: string | null; provider_reason: string | null; provider_category: string | null };
type Editing = { row: Row | null; copy?: boolean };

export default function Templates({ templates, placeholders, live }: { templates: Paginated<Row>; placeholders: string[]; live: boolean }) {
    const { t, can } = useApp();
    const { errors } = usePage<SharedProps>().props;
    const [editing, setEditing] = useState<Editing | null>(null);
    const [busy, setBusy] = useState(false);

    return (
        <AppLayout title={t.templates} actions={<button type="button" className="btn" onClick={() => setEditing({ row: null })}>{t.newTemplate}</button>}>
            <Tabs />
            {errors.template && <p role="alert" className="notice notice-error">{errors.template}</p>}
            {templates.data.length === 0 && <section className="card"><Empty>{t.noTemplates}</Empty></section>}
            {templates.data.map((x) => (
                <article key={x.id} className="card space-y-3 p-5">
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <h2><bdi>{x.name}</bdi></h2>
                        <span className="badge">{t.channelNames[x.channel]}</span>
                        <span className="muted">{t.purposes[x.purpose]} · {t.languages[x.language]}</span>
                        {!x.is_active && <span className="badge badge-off">{t.inactive}</span>}
                    </div>
                    <MessageText {...x} />
                    {x.channel === 'whatsapp' && (
                        <p className="muted">{t.metaStatus}: <strong>{x.provider_status ? t.providerStatuses[x.provider_status] ?? x.provider_status : t.notSentToMeta}</strong>{x.provider_reason && <> (<bdi>{x.provider_reason}</bdi>)</>}{!live && ` · ${t.metaNeedsLive}`}</p>
                    )}
                    <div className="flex flex-wrap gap-x-4 gap-y-2">
                        {!x.locked && <button type="button" className="link" aria-label={`${t.edit}: ${x.name}`} onClick={() => setEditing({ row: x })}>{t.edit}</button>}
                        <button type="button" className="link" aria-label={`${t.copy}: ${x.name}`} onClick={() => setEditing({ row: x, copy: true })}>{t.copy}</button>
                        {x.locked && <button type="button" className="link" aria-label={`${x.is_active ? t.switchOff : t.switchOn}: ${x.name}`} onClick={() => router.put(`/messaging/templates/${x.id}`, { is_active: !x.is_active }, { preserveScroll: true })}>{x.is_active ? t.switchOff : t.switchOn}</button>}
                        {x.channel === 'whatsapp' && live && can('campaigns.approve') && <button type="button" className="link" disabled={busy} aria-label={`${x.provider_status ? t.askMeta : t.sendToMeta}: ${x.name}`} onClick={() => router.post(`/messaging/templates/${x.id}/provider`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{x.provider_status ? t.askMeta : t.sendToMeta}</button>}
                    </div>
                    {x.locked && <p className="muted text-sm">{t.templateLocked}</p>}
                </article>
            ))}
            <Pagination page={templates} />
            {editing && <Editor {...editing} placeholders={placeholders} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function Editor({ row, copy, placeholders, onClose }: Editing & { placeholders: string[]; onClose: () => void }) {
    const { t } = useApp();
    const area = useRef<HTMLTextAreaElement>(null);
    const form = useForm({
        channel: row?.channel ?? 'whatsapp', language: row?.language ?? 'ur', purpose: row?.purpose ?? 'institutional', name: copy ? '' : row?.name ?? '',
        subject: row?.subject ?? '', body: row?.body ?? '', is_active: copy ? true : row?.is_active ?? true,
    });
    const { data, setData, errors } = form;
    const whatsapp = data.channel === 'whatsapp';
    form.transform((d) => ({ ...d, subject: whatsapp ? null : d.subject }));
    const names = (values: Record<string, string>) => Object.entries(values).map(([k, v]) => <option key={k} value={k}>{v}</option>);
    const insert = (name: string) => {
        const at = area.current?.selectionStart ?? data.body.length;
        setData('body', `${data.body.slice(0, at)}{{${name}}}${data.body.slice(area.current?.selectionEnd ?? at)}`);
        area.current?.focus();
    };

    return (
        <Modal title={row && !copy ? t.editTemplate : t.newTemplate} onClose={onClose}>
            <form onSubmit={(e) => { e.preventDefault(); form.submit(row && !copy ? 'put' : 'post', `/messaging/templates${row && !copy ? `/${row.id}` : ''}`, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 md:grid-cols-2">
                    <Select label={t.channel} value={data.channel} error={errors.channel} onChange={(e) => setData('channel', e.target.value)}>{names(t.channelNames)}</Select>
                    <Select label={t.messageLanguage} value={data.language} error={errors.language} onChange={(e) => setData('language', e.target.value)}>{names(t.languages)}</Select>
                    <div className="md:col-span-2"><Select label={t.purpose} help={t.purposeHelp[data.purpose]} value={data.purpose} error={errors.purpose} onChange={(e) => setData('purpose', e.target.value)}>{names(t.purposes)}</Select></div>
                    <div className="md:col-span-2"><Field label={t.templateName} required dir={whatsapp ? 'ltr' : 'auto'} maxLength={255} help={whatsapp ? t.templateNameHelp : undefined} value={data.name} error={errors.name} onChange={(e) => setData('name', e.target.value)} /></div>
                    {!whatsapp && <div className="md:col-span-2"><Field label={t.subjectLine} required dir={data.language === 'ur' ? 'rtl' : 'ltr'} maxLength={200} value={data.subject} error={errors.subject} onChange={(e) => setData('subject', e.target.value)} /></div>}
                    <div className="md:col-span-2">
                        <label htmlFor="body" className="mb-1 block">{t.messageText}</label>
                        <textarea id="body" ref={area} rows={6} required maxLength={whatsapp ? 1024 : 10000} className="field" dir={data.language === 'ur' ? 'rtl' : 'ltr'} aria-invalid={!!errors.body} aria-describedby="body-note" value={data.body} onChange={(e) => setData('body', e.target.value)} />
                        <div id="body-note">{errors.body && <p role="alert" className="mt-1 text-[var(--color-error)]">{errors.body}</p>}</div>
                        <p className="muted mt-2">{t.insertHelp}</p>
                        <div className="mt-1 flex flex-wrap gap-2">{placeholders.map((p) => <button key={p} type="button" className="badge cursor-pointer" onClick={() => insert(p)}>+ {t.placeholders[p]}</button>)}</div>
                    </div>
                    {row && !copy && <label className="flex items-center gap-2"><input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />{t.isActive}</label>}
                </div>
                <div className="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={form.processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
