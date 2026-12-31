import { router } from '@inertiajs/react';
import { useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { CountryOptions, sessionName, text, useOptionList, type Options, type Values } from '@/components/records';
import { Empty, Field, Modal, Pagination, Select, Submit, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type Unit } from '@/lib/app';
import { Tabs } from './shared';

type Segment = { id: number; name: string; filters: Values; is_active: boolean; by: string; approver: string | null; people: number | null };
type Shared = { options: Options & { cities: Unit[] }; countries: string[]; events: { id: number; title: string }[] };
const keys = ['category', 'status', 'department', 'branch', 'course', 'session', 'graduation_year', 'admission_year', 'gender', 'city', 'country', 'event'];

export default function Audiences({ segments, ...shared }: Shared & { segments: Paginated<Segment> }) {
    const { t, can } = useApp();
    const [editing, setEditing] = useState<Segment | 'new' | null>(null);
    const describe = useDescription(shared);

    return (
        <AppLayout title={t.audiences_} actions={<button type="button" className="btn" onClick={() => setEditing('new')}>{t.newAudience}</button>}>
            <Tabs />
            <p className="muted">{t.audienceHelp}</p>
            <section className="card overflow-hidden">
                {segments.data.length === 0 ? <Empty>{t.noAudiences}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.name}</th><th>{t.whoIsIn}</th><th>{t.people}</th><th>{t.status}</th><th>{t.action}</th></tr></thead>
                            <tbody>{segments.data.map((s) => (
                                <tr key={s.id}>
                                    <td><bdi>{s.name}</bdi><br /><span className="muted"><bdi>{s.by}</bdi></span></td>
                                    <td className="min-w-48">{describe(s.filters)}</td>
                                    <td>{s.people ?? '—'}</td>
                                    <td>{!s.is_active ? <span className="badge badge-off">{t.inactive}</span> : s.approver ? <><span className="badge">{t.approved}</span><br /><span className="muted"><bdi>{s.approver}</bdi></span></> : <span className="badge badge-off">{t.needsApproval}</span>}</td>
                                    <td className="whitespace-nowrap">
                                        <button type="button" className="link" aria-label={`${t.edit}: ${s.name}`} onClick={() => setEditing(s)}>{t.edit}</button>
                                        {!s.approver && s.is_active && can('campaigns.approve') && can('people.view') && <> · <button type="button" className="link" aria-label={`${t.approve}: ${s.name}`} onClick={() => router.post(`/messaging/audiences/${s.id}/approve`, {}, { preserveScroll: true })}>{t.approve}</button></>}
                                    </td>
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                )}
                <Pagination page={segments} />
            </section>
            {editing && <Editor segment={editing === 'new' ? null : editing} {...shared} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function useDescription({ options, events }: Shared) {
    const { t, country } = useApp();
    const unit = (list: Unit[], id: string) => {
        const found = list.find((u) => String(u.id) === String(id));

        return found ? <UnitName unit={found} /> : `#${id}`;
    };

    return (f: Values): ReactNode => {
        const show: Record<string, (v: string) => ReactNode> = {
            category: (v) => t.categories[v], status: (v) => t.statuses[v], gender: (v) => t.genders[v], country,
            department: (v) => unit(options.departments, v), branch: (v) => unit(options.branches, v), course: (v) => unit(options.courses, v), city: (v) => unit(options.cities, v),
            session: (v) => { const s = options.sessions.find((x) => String(x.id) === String(v)); return s ? sessionName(s) : `#${v}`; },
            graduation_year: (v) => `${t.graduationYear}: ${v}`, admission_year: (v) => `${t.admissionYear}: ${v}`,
            event: (v) => <>{t.registeredFor}: <bdi>{events.find((e) => String(e.id) === String(v))?.title ?? `#${v}`}</bdi></>,
        };
        const parts = keys.filter((k) => f[k]);

        return parts.length === 0 ? t.audiences.everyone : parts.map((k, i) => <span key={k}>{i > 0 && ' · '}{show[k](f[k])}</span>);
    };
}

function Editor({ segment, options, countries, events, onClose }: Shared & { segment: Segment | null; onClose: () => void }) {
    const { t } = useApp();
    const list = useOptionList();
    const form = useForm<{ name: string; is_active: boolean; filters: Values }>({
        name: segment?.name ?? '', is_active: segment?.is_active ?? true, filters: Object.fromEntries(keys.map((k) => [k, text(segment?.filters[k])])),
    });
    const f = form.data.filters;
    const errors = form.errors as Record<string, string>;
    const set = (change: Values) => form.setData('filters', { ...f, ...change });
    const select = (key: string, label: string, any: string, children: ReactNode) => (
        <Select label={label} value={f[key]} error={errors[`filters.${key}`]} onChange={(e) => set({ [key]: e.target.value, ...(key === 'department' ? { course: '' } : {}) })}><option value="">{any}</option>{children}</Select>
    );
    const names = (values: Record<string, string>) => Object.entries(values).map(([k, v]) => <option key={k} value={k}>{v}</option>);
    const year = (key: string, label: string) => <Field label={label} type="number" min={1300} max={2200} value={f[key]} error={errors[`filters.${key}`]} onChange={(e) => set({ [key]: e.target.value })} />;

    return (
        <Modal title={segment ? t.editAudience : t.newAudience} onClose={onClose}>
            <form onSubmit={(e) => { e.preventDefault(); form.submit(segment ? 'put' : 'post', `/messaging/audiences${segment ? `/${segment.id}` : ''}`, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 md:grid-cols-2">
                    <div className="md:col-span-2"><Field label={t.name} required dir="auto" maxLength={255} value={form.data.name} error={errors.name} onChange={(e) => form.setData('name', e.target.value)} /></div>
                    <p className="muted md:col-span-2">{t.audienceFilters}</p>
                    {select('category', t.category, t.allCategories, names(t.categories))}
                    {select('status', t.status, t.allStatuses, names(t.statuses))}
                    {select('department', t.department, t.anyDepartment, list(options.departments, f.department))}
                    {select('course', t.course, t.anyCourse, list(options.courses.filter((c) => !f.department || String(c.department_id) === f.department), f.course))}
                    {select('branch', t.branch, t.anyBranch, list(options.branches, f.branch))}
                    {select('session', t.session, t.anySession, options.sessions.map((s) => <option key={s.id} value={s.id}>{sessionName(s)}</option>))}
                    {year('graduation_year', `${t.graduationYear} (${t.yearFilterHelp})`)}
                    {year('admission_year', t.admissionYear)}
                    {select('gender', t.gender, t.anyGender, names(t.genders))}
                    {select('city', t.city, t.anyCity, list(options.cities, f.city))}
                    {select('country', t.country, t.anyCountry, <CountryOptions codes={countries} />)}
                    {select('event', t.registeredFor, t.notSet, events.map((e) => <option key={e.id} value={e.id}>{e.title}</option>))}
                    {segment && <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />{t.isActive}</label>}
                </div>
                <div className="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={form.processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
