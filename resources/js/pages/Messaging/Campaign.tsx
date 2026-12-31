import { Deferred, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { RecordDialog } from '@/components/records';
import { Card, ConfirmDialog, Empty, Field, Ltr, Pagination } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type SharedProps } from '@/lib/app';
import CampaignDialog from './CampaignDialog';
import type { CampaignRow } from './Campaigns';
import { MessageText, type Choices } from './shared';

type Counts = Record<string, number>;
type Recipient = { id: number; person_id: number; name: string; archived: boolean; address: string | null; status: string; reason: string | null; attempts: number; error: string | null; at: string | null };
type Props = Partial<Choices> & {
    campaign: CampaignRow & { note: string | null; event: string | null; by: string; approver: string | null; segment_ready: boolean; started_at: string | null; finished_at: string | null };
    template: { subject: string | null; body: string; language: string; provider_status: string | null };
    footer: string | null; live: boolean; counts: Counts; reasons: Counts; errors_: { error: string | null; n: number }[];
    preview?: { total: number; reasons: Counts } | null; recipients: Paginated<Recipient> | null; filter: string | null;
};

export default function Campaign({ campaign, template, footer, live, counts, reasons, errors_, preview, recipients, filter, ...choices }: Props) {
    const { t, date, moment, can } = useApp();
    const { errors } = usePage<SharedProps>().props;
    const [dialog, setDialog] = useState<'edit' | 'return' | 'approve' | 'cancel' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);
    const url = `/messaging/campaigns/${campaign.id}`;
    const status = campaign.status;
    const approver = can('campaigns.approve');
    const before = ['draft', 'submitted', 'approved'].includes(status);
    // Until approval the channel's present state counts; afterwards what was approved.
    const real = campaign.driver ? campaign.driver === 'live' : live;
    const close = () => setDialog(null);
    const act = (path: string, data = {}) => router.post(`${url}/${path}`, data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); close(); } });
    const waiting = status === 'sending' || (status === 'approved' && !campaign.scheduled_at);
    useEffect(() => {
        if (!waiting) return;
        const timer = setInterval(() => router.reload({ only: ['campaign', 'counts', 'reasons', 'errors_', 'recipients'] }), 4000);

        return () => clearInterval(timer);
    }, [waiting]);

    const button = (label: string, onClick: () => void, style = '') => <button type="button" className={`btn ${style}`} disabled={busy} onClick={onClick}>{label}</button>;
    const details: [string, ReactNode][] = [
        [t.status, <span className="badge">{t.campaignStatuses[status]}</span>],
        [t.channel, `${t.channelNames[campaign.channel]} · ${t.purposes[campaign.purpose]}`],
        [t.whoGets, <bdi>{campaign.segment}</bdi>],
        [t.template, <bdi>{campaign.template}</bdi>],
        [t.aboutEvent, campaign.event && <bdi>{campaign.event}</bdi>],
        [t.sendAt, campaign.scheduled_at ? moment(campaign.scheduled_at) : t.afterApproval],
        [t.preparedBy, <bdi>{campaign.by}</bdi>],
        [t.approvedBy, campaign.approver && <bdi>{campaign.approver}</bdi>],
        [t.sentBetween, campaign.started_at && <>{date(campaign.started_at)}{campaign.finished_at && <> – {date(campaign.finished_at)}</>}</>],
    ];
    const list = (values: Counts, names: Record<string, string>) => <ul>{Object.entries(values).map(([k, n]) => <li key={k}>{names[k] ?? k}: <strong>{n}</strong></li>)}</ul>;

    return (
        <AppLayout title={campaign.name} actions={(
            <div className="flex flex-wrap gap-2">
                <Link href="/messaging/campaigns" className="btn btn-outline">{t.back}</Link>
                {status === 'draft' && button(t.edit, () => setDialog('edit'), 'btn-outline')}
                {status === 'draft' && button(t.delete, () => setDialog('delete'), 'btn-outline')}
                {status === 'draft' && button(t.askApproval, () => act('submit'))}
                {status === 'submitted' && approver && button(t.returnIt, () => setDialog('return'), 'btn-outline')}
                {status === 'submitted' && approver && button(real ? t.approveSend : t.approveTest, () => setDialog('approve'))}
                {status === 'paused' && approver && button(t.resume, () => act('resume'))}
                {status === 'done' && approver && real && counts.failed > 0 && button(t.retryFailed, () => act('retry'), 'btn-outline')}
                {['submitted', 'approved', 'sending', 'paused'].includes(status) && button(t.stopCampaign, () => setDialog('cancel'), 'btn-danger')}
            </div>
        )}>
            {!real && <p className="notice notice-warning">! {t.testModeText}</p>}
            {errors.campaign && <p role="alert" className="notice notice-error">{errors.campaign}</p>}
            {status === 'draft' && campaign.note && <p className="notice notice-warning">! {t.returnedBecause}: <bdi>{campaign.note}</bdi></p>}
            {status === 'paused' && <p role="alert" className="notice notice-error">{t.pausedText} <bdi>{campaign.note ?? t.stoppedUnexpectedly}</bdi></p>}
            {status === 'submitted' && !approver && <p className="notice">{t.waitingForApproval}</p>}
            {before && !campaign.segment_ready && <p className="notice notice-warning">! {t.audienceNotReady}</p>}

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Card>
                    <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                        {details.map(([label, value]) => <div key={label} className="sm:contents"><dt className="muted">{label}</dt><dd className="break-words">{value || '—'}</dd></div>)}
                    </dl>
                </Card>
                <Card title={t.messageText}><MessageText {...template} footer={footer} /><p className="muted mt-2 text-sm">{t.placeholderNote}</p></Card>
            </div>

            {before && campaign.segment_ready && (
                <Card title={t.whoWillGet}>
                    <Deferred data="preview" fallback={<p className="muted">{t.counting}</p>}>
                        <>{preview && (
                            <div className="space-y-3" aria-live="polite">
                                <p>{t.canReceive}: <strong className="text-[28px] text-[var(--color-primary-strong)]">{preview.total}</strong></p>
                                {Object.keys(preview.reasons).length > 0 && <div><p className="muted">{t.leftOut}</p>{list(preview.reasons, t.skipReasons)}</div>}
                                <p className="muted text-sm">{t.checkedAgain}</p>
                            </div>
                        )}</>
                    </Deferred>
                </Card>
            )}

            {campaign.started_at && (
                <Card title={t.results}>
                    <Results counts={counts} real={real} email={campaign.channel === 'email'} />
                    {Object.keys(reasons).length > 0 && <div className="mt-4"><h3>{t.leftOut}</h3>{list(reasons, t.skipReasons)}</div>}
                    {errors_.length > 0 && <div className="mt-4"><h3>{t.whyFailed}</h3><ul>{errors_.map((e, i) => <li key={i}><bdi>{e.error ?? '—'}</bdi>: <strong>{e.n}</strong></li>)}</ul></div>}
                </Card>
            )}

            {recipients && (
                <section className="card overflow-hidden">
                    <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                        <h2>{t.recipients}</h2>
                        <select className="field w-auto" aria-label={t.status} value={filter ?? ''} onChange={(e) => router.get(url, e.target.value ? { status: e.target.value } : {}, { preserveScroll: true, preserveState: true })}>
                            <option value="">{t.allStatuses}</option>{Object.entries(t.messageStatuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                    </div>
                    {recipients.data.length === 0 ? <Empty>{t.noRecipients}</Empty> : (
                        <div className="relative overflow-x-auto">
                            <table className="table">
                                <thead><tr><th>{t.name}</th><th>{t.sentTo}</th><th>{t.status}</th></tr></thead>
                                <tbody>{recipients.data.map((r) => (
                                    <tr key={r.id}>
                                        <td>{r.archived ? <bdi>{r.name}</bdi> : <Link className="link" href={`/people/${r.person_id}`}><bdi>{r.name}</bdi></Link>}</td>
                                        <td className="whitespace-nowrap"><Ltr>{r.address ?? '—'}</Ltr></td>
                                        <td><span className={`badge ${['sent', 'delivered', 'read'].includes(r.status) ? '' : 'badge-off'}`}>{t.messageStatuses[r.status]}</span>{r.reason && <> {t.skipReasons[r.reason]}</>}{r.error && <> <bdi>{r.error}</bdi></>}{r.at && <span className="muted"> · {date(r.at)}</span>}</td>
                                    </tr>
                                ))}</tbody>
                            </table>
                        </div>
                    )}
                    <Pagination page={recipients} />
                </section>
            )}

            {dialog === 'edit' && choices.segments && <CampaignDialog campaign={campaign} choices={choices as Choices} onClose={close} />}
            {dialog === 'return' && (
                <RecordDialog title={t.returnIt} url={`${url}/return`} initial={{ note: '' }} onClose={close}>
                    {({ data, set, errors: e }) => <div className="md:col-span-2"><Field label={t.returnReason} required dir="auto" maxLength={255} value={data.note} error={e.note} onChange={(x) => set({ note: x.target.value })} /></div>}
                </RecordDialog>
            )}
            <ConfirmDialog open={dialog === 'approve'} busy={busy || !preview} title={real ? t.approveSend : t.approveTest} text={(real ? t.approveLiveText : t.approveTestText).replace(':n', String(preview?.total ?? '…'))} onClose={close} onConfirm={() => act('approve', { live })} />
            <ConfirmDialog open={dialog === 'cancel'} danger busy={busy} title={t.stopCampaign} text={t.stopCampaignText} onClose={close} onConfirm={() => act('cancel')} />
            <ConfirmDialog open={dialog === 'delete'} danger busy={busy} title={t.delete} text={t.deleteDraftText} onClose={close} onConfirm={() => router.delete(url)} />
        </AppLayout>
    );
}

/** Each step includes the ones after it: a message that was read was also delivered and sent. */
function Results({ counts, real, email }: { counts: Counts; real: boolean; email: boolean }) {
    const { t } = useApp();
    const n = (...keys: string[]) => keys.reduce((sum, k) => sum + (counts[k] ?? 0), 0);
    const total = Object.values(counts).reduce((a, b) => a + b, 0) - n('skipped');
    const rows: [string, number][] = real
        ? [[t.messageStatuses.sent, n('sent', 'delivered', 'read')], ...(email ? [] : [[t.messageStatuses.delivered, n('delivered', 'read')], [t.messageStatuses.read, n('read')]] as [string, number][]), [t.messageStatuses.failed, n('failed')]]
        : [[t.messageStatuses.simulated, n('simulated')]];
    const rest: [string, number][] = [[t.messageStatuses.pending, n('pending', 'sending')], [t.messageStatuses.unknown, n('unknown')]];

    return (
        <div className="space-y-3">
            {[...rows, ...rest.filter(([, value]) => value > 0)].map(([label, value]) => (
                <div key={label}>
                    <div className="flex justify-between gap-4"><span>{label}</span><span><strong>{value}</strong> {t.of} {total}</span></div>
                    <div className="h-2 overflow-hidden rounded-[var(--radius-pill)] bg-[var(--color-bg-muted)]" aria-hidden="true"><div className="h-full bg-[var(--color-primary)]" style={{ width: `${total ? (value / total) * 100 : 0}%` }} /></div>
                </div>
            ))}
            {real && email && <p className="muted text-sm">{t.emailNote}</p>}
            {real && !email && <p className="muted text-sm">{t.readNote}</p>}
            {n('unknown') > 0 && <p className="muted text-sm">{t.unknownNote}</p>}
        </div>
    );
}
