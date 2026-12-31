import { RecordDialog, pick } from '@/components/records';
import { Field, Select } from '@/components/ui';
import { useApp } from '@/lib/app';
import { MessageText, type Choices } from './shared';

const blank = { name: '', segment_id: '', template_id: '', event_id: '', scheduled_at: '' };

export default function CampaignDialog({ campaign, choices, event, onClose }: { campaign?: { id: number } & object; choices: Choices; event?: number | null; onClose: () => void }) {
    const { t } = useApp();

    return (
        <RecordDialog title={campaign ? t.editCampaign : t.newCampaign} url={campaign ? `/messaging/campaigns/${campaign.id}` : '/messaging/campaigns'} method={campaign ? 'put' : 'post'}
            initial={campaign ? pick(blank, campaign) : { ...blank, event_id: event ? String(event) : '' }} onClose={onClose}>
            {({ data, set, errors }) => {
                const chosen = choices.templates.find((x) => String(x.id) === data.template_id);

                return (
                    <>
                        <div className="md:col-span-2"><Field label={t.campaignName} required dir="auto" maxLength={255} help={t.campaignNameHelp} value={data.name} error={errors.name} onChange={(e) => set({ name: e.target.value })} /></div>
                        <Select label={t.whoGets} required value={data.segment_id} error={errors.segment_id} onChange={(e) => set({ segment_id: e.target.value })}><option value="">{t.choose}</option>{choices.segments.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                        <Select label={t.template} required value={data.template_id} error={errors.template_id} onChange={(e) => set({ template_id: e.target.value })}><option value="">{t.choose}</option>{choices.templates.map((x) => <option key={x.id} value={x.id}>{x.name} · {t.channelNames[x.channel]} · {t.purposes[x.purpose]}</option>)}</Select>
                        <Select label={t.aboutEvent} help={t.aboutEventHelp} value={data.event_id} error={errors.event_id} onChange={(e) => set({ event_id: e.target.value })}><option value="">{t.none}</option>{choices.events.map((x) => <option key={x.id} value={x.id}>{x.title}</option>)}</Select>
                        <Field label={t.sendAt} type="datetime-local" help={t.sendAtHelp} value={data.scheduled_at} error={errors.scheduled_at} onChange={(e) => set({ scheduled_at: e.target.value })} />
                        {chosen && <div className="md:col-span-2"><MessageText {...chosen} /></div>}
                    </>
                );
            }}
        </RecordDialog>
    );
}
