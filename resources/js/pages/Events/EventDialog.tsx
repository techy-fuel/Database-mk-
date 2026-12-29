import { RecordDialog, pick, useOptionList, type Options } from '@/components/records';
import { Field, Select, TextArea } from '@/components/ui';
import { useApp, type Unit } from '@/lib/app';

export type EventData = {
    id: number; title: string; description: string | null; location: string | null; starts_at: string; ends_at: string | null;
    department_id: number | null; branch_id: number | null; department: Unit | null; branch: Unit | null; audience: string; capacity: number | null; status: string;
};
export type EventChoices = { options: Options; unrestricted: boolean; audiences: string[] };

const blank = { title: '', description: '', starts_at: '', ends_at: '', location: '', department_id: '', branch_id: '', audience: 'everyone', capacity: '', status: 'planned' };

export default function EventDialog({ event, options, unrestricted, audiences, onClose }: EventChoices & { event?: EventData; onClose: () => void }) {
    const { t } = useApp();
    const list = useOptionList();
    const any = unrestricted ? t.wholeInstitution : t.notSet;

    return (
        <RecordDialog title={event ? t.editEvent : t.newEvent} url={event ? `/events/${event.id}` : '/events'} method={event ? 'put' : 'post'} initial={event ? pick(blank, event) : blank} onClose={onClose}>
            {({ data, set, errors }) => (
                <>
                    <div className="md:col-span-2"><Field label={t.eventTitle} required dir="auto" maxLength={255} value={data.title} error={errors.title} onChange={(e) => set({ title: e.target.value })} /></div>
                    <Field label={t.startsAt} type="datetime-local" required value={data.starts_at} error={errors.starts_at} onChange={(e) => set({ starts_at: e.target.value })} />
                    <Field label={t.endsAt} type="datetime-local" value={data.ends_at} error={errors.ends_at} onChange={(e) => set({ ends_at: e.target.value })} />
                    <Field label={t.location} dir="auto" maxLength={255} value={data.location} error={errors.location} onChange={(e) => set({ location: e.target.value })} />
                    <Select label={t.audience} value={data.audience} error={errors.audience} onChange={(e) => set({ audience: e.target.value })}>{audiences.map((a) => <option key={a} value={a}>{t.audiences[a]}</option>)}</Select>
                    <Select label={t.department} value={data.department_id} error={errors.department_id} onChange={(e) => set({ department_id: e.target.value })}><option value="">{any}</option>{list(options.departments, data.department_id)}</Select>
                    <Select label={t.branch} value={data.branch_id} error={errors.branch_id} onChange={(e) => set({ branch_id: e.target.value })}><option value="">{any}</option>{list(options.branches, data.branch_id)}</Select>
                    <Field label={t.capacity} type="number" min={1} help={t.capacityHelp} value={data.capacity} error={errors.capacity} onChange={(e) => set({ capacity: e.target.value })} />
                    {event && <Select label={t.status} value={data.status} error={errors.status} onChange={(e) => set({ status: e.target.value })}>{Object.entries(t.eventStatuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>}
                    <div className="md:col-span-2"><TextArea label={t.description} dir="auto" maxLength={5000} value={data.description} error={errors.description} onChange={(e) => set({ description: e.target.value })} /></div>
                </>
            )}
        </RecordDialog>
    );
}
