import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Pagination } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';
import CampaignDialog from './CampaignDialog';
import { Tabs, type Choices } from './shared';

export type CampaignRow = { id: number; name: string; status: string; driver: string | null; scheduled_at: string | null; template: string; channel: string; purpose: string; segment: string };

export default function Campaigns({ campaigns, forEvent, ...choices }: Choices & { campaigns: Paginated<CampaignRow & { counts: Record<string, number> }>; forEvent: number | null }) {
    const { t, moment } = useApp();
    const ready = choices.segments.length > 0 && choices.templates.length > 0;
    const [adding, setAdding] = useState(ready && forEvent !== null);

    return (
        <AppLayout title={t.campaigns} actions={ready && <button type="button" className="btn" onClick={() => setAdding(true)}>{t.newCampaign}</button>}>
            <Tabs />
            {!ready && <p className="notice">{t.campaignNeeds}</p>}
            <section className="card overflow-hidden">
                {campaigns.data.length === 0 ? <Empty>{t.noCampaigns}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.campaignName}</th><th>{t.status}</th><th>{t.whoGets}</th><th>{t.results}</th></tr></thead>
                            <tbody>
                                {campaigns.data.map((c) => (
                                    <tr key={c.id}>
                                        <td><Link className="link" href={`/messaging/campaigns/${c.id}`}><bdi>{c.name}</bdi></Link><br /><span className="muted">{t.channelNames[c.channel]} · {t.purposes[c.purpose]}</span></td>
                                        <td><span className={`badge ${['sending', 'done'].includes(c.status) ? '' : 'badge-off'}`}>{t.campaignStatuses[c.status]}</span>{c.driver === 'mock' && <> <span className="badge badge-off">{t.testMode}</span></>}{c.status === 'approved' && c.scheduled_at && <><br /><span className="muted">{moment(c.scheduled_at)}</span></>}</td>
                                        <td><bdi>{c.segment}</bdi></td>
                                        <td>{Object.keys(c.counts).length === 0 ? '—' : Object.keys(t.messageStatuses).filter((k) => c.counts[k]).map((k) => <span key={k} className="block whitespace-nowrap">{t.messageStatuses[k]}: {c.counts[k]}</span>)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={campaigns} />
            </section>
            {adding && <CampaignDialog choices={choices} event={forEvent} onClose={() => setAdding(false)} />}
        </AppLayout>
    );
}
