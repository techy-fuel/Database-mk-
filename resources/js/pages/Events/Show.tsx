import { Link, router, useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { text, useOptionList, type Values } from '@/components/records';
import { Card, ConfirmDialog, Empty, Field, Ltr, Pagination, Select, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';
import EventDialog, { type EventChoices, type EventData } from './EventDialog';

type Named = { person_id: number; full_name: string; father_name: string | null; phone: string | null };
type Participant = Named & { id: number; attendance: string; archived: boolean };
type Props = EventChoices & {
    event: EventData; counts: { registered: number; present: number; absent: number }; participants: Paginated<Participant> | null; found: Paginated<Named> | null;
    search: Values; manageable: boolean; started: boolean;
};

const Person = ({ p }: { p: Named }) => <><bdi>{p.full_name}</bdi>{p.father_name && <span className="muted"> · <bdi>{p.father_name}</bdi></span>}</>;

export default function Show({ event, counts, participants, found, search, manageable, started, ...choices }: Props) {
    const { t, moment, can } = useApp();
    const [editing, setEditing] = useState(false);
    const [removing, setRemoving] = useState<Participant | null>(null);
    const [problem, setProblem] = useState('');
    const url = `/events/${event.id}`;
    const planned = event.status === 'planned';
    const options = { preserveScroll: true, onError: (e: Record<string, string>) => setProblem(Object.values(e)[0]), onSuccess: () => setProblem('') };
    const hidden = participants ? counts.registered - participants.total : 0;

    const details: [string, ReactNode][] = [
        [t.startsAt, moment(event.starts_at)],
        [t.endsAt, event.ends_at && moment(event.ends_at)],
        [t.location, event.location && <bdi>{event.location}</bdi>],
        [t.organisedBy, event.department || event.branch ? <>{event.department && <UnitName unit={event.department} />}{event.department && event.branch && ' · '}{event.branch && <UnitName unit={event.branch} />}</> : t.wholeInstitution],
        [t.audience, t.audiences[event.audience]],
        [t.registered, <>{counts.registered}{event.capacity && ` / ${event.capacity}`}</>],
        [t.attendance, `${t.attendances.present}: ${counts.present} · ${t.attendances.absent}: ${counts.absent}`],
        [t.description, event.description && <bdi className="whitespace-pre-wrap">{event.description}</bdi>],
    ];

    return (
        <AppLayout title={event.title} actions={(
            <div className="flex flex-wrap gap-2">
                <Link href="/events" className="btn btn-outline">{t.back}</Link>
                {planned && can('campaigns.manage') && <Link href={`/messaging/campaigns?event=${event.id}`} className="btn btn-outline">{t.announce}</Link>}
                {manageable && <button type="button" className="btn" onClick={() => setEditing(true)}>{t.editEvent}</button>}
            </div>
        )}>
            {!planned && <p className="notice notice-warning">! {t.cancelledNotice}</p>}
            {problem && <p role="alert" className="notice notice-error">{problem}</p>}
            <Card>
                <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                    {details.map(([label, value]) => <div key={label} className="sm:contents"><dt className="muted">{label}</dt><dd className="break-words">{value || '—'}</dd></div>)}
                </dl>
            </Card>

            {participants && (
                <section className="card overflow-hidden">
                    <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                        <h2>{t.participants}</h2>
                        {manageable && planned && !found && <button type="button" className="btn btn-outline" onClick={() => router.get(url, { adding: 1 }, { preserveScroll: true, preserveState: true })}>{t.addParticipants}</button>}
                    </div>
                    {manageable && planned && !started && counts.registered > 0 && <p className="muted px-4 pb-3">{t.attendanceLater}</p>}
                    {found && <Finder url={url} found={found} search={search} options={choices.options} audience={event.audience} />}
                    {participants.data.length === 0 ? <Empty>{t.noParticipants}</Empty> : (
                        <div className="relative overflow-x-auto">
                            <table className="table">
                                <thead><tr><th>{t.name}</th><th>{t.phone}</th><th>{t.attendance}</th>{manageable && <th>{t.action}</th>}</tr></thead>
                                <tbody>
                                    {participants.data.map((p) => (
                                        <tr key={p.id}>
                                            <td>{p.archived ? <Person p={p} /> : <Link className="link" href={`/people/${p.person_id}`}><Person p={p} /></Link>}</td>
                                            <td className="whitespace-nowrap"><Ltr>{p.phone}</Ltr></td>
                                            <td>{manageable && planned && started ? (
                                                <select className="field min-w-32" aria-label={`${t.attendance}: ${p.full_name}`} value={p.attendance} onChange={(e) => router.put(`${url}/registrations/${p.id}`, { attendance: e.target.value }, options)}>
                                                    {Object.entries(t.attendances).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                                </select>
                                            ) : <span className={`badge ${p.attendance === 'present' ? '' : 'badge-off'}`}>{t.attendances[p.attendance]}</span>}</td>
                                            {manageable && <td>{p.attendance === 'unknown' && <button type="button" className="link" aria-label={`${t.unregister}: ${p.full_name}`} onClick={() => setRemoving(p)}>{t.remove}</button>}</td>}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {hidden > 0 && <p className="muted p-4">+ {hidden} {t.hiddenParticipants}</p>}
                    <Pagination page={participants} />
                </section>
            )}

            {editing && <EventDialog event={event} {...choices} onClose={() => setEditing(false)} />}
            <ConfirmDialog open={!!removing} title={t.unregister} text={removing?.full_name ?? ''} onClose={() => setRemoving(null)}
                onConfirm={() => router.delete(`${url}/registrations/${removing!.id}`, { ...options, onFinish: () => setRemoving(null) })} />
        </AppLayout>
    );
}

/** Finds people of the event's audience who are not registered yet. */
function Finder({ url, found, search, options, audience }: { url: string; found: Paginated<Named>; search: Values; options: EventChoices['options']; audience: string }) {
    const { t } = useApp();
    const list = useOptionList();
    const [form, setForm] = useState<Values>({ find: text(search.find), department: text(search.department), graduation_year: text(search.graduation_year) });
    const { data, setData, transform, post, processing, errors, clearErrors } = useForm<{ people: number[] }>({ people: [] });
    const page = found.data.map((p) => p.person_id);
    const chosen = data.people.filter((id) => page.includes(id));
    // Only what is ticked on the page in view, never a forgotten choice from an earlier page.
    transform(() => ({ people: chosen }));

    return (
        <div className="space-y-4 border-y border-[var(--color-border)] p-4">
            <form role="search" className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4" onSubmit={(e) => { e.preventDefault(); router.get(url, { adding: 1, ...Object.fromEntries(Object.entries(form).filter(([, v]) => v)) }, { preserveScroll: true, preserveState: true }); }}>
                <Field label={t.search} type="search" placeholder={t.searchPeople} value={form.find} onChange={(e) => setForm({ ...form, find: e.target.value })} />
                <Select label={t.department} value={form.department} onChange={(e) => setForm({ ...form, department: e.target.value })}><option value="">{t.anyDepartment}</option>{list(options.departments, form.department)}</Select>
                {['graduate', 'everyone'].includes(audience) && <Field label={t.graduationYear} type="number" min={1300} max={2200} value={form.graduation_year} onChange={(e) => setForm({ ...form, graduation_year: e.target.value })} />}
                <div className="flex gap-2">
                    <button className="btn">{t.search}</button>
                    <button type="button" className="btn btn-outline" onClick={() => router.get(url, {}, { preserveScroll: true, preserveState: true })}>{t.close}</button>
                </div>
            </form>
            {found.data.length === 0 ? <p className="muted">{t.noFound}</p> : (
                <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); post(`${url}/registrations`, { preserveScroll: true, onSuccess: () => setData('people', []) }); }}>
                    <p><strong>{found.total}</strong> {t.found}</p>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={chosen.length === page.length} onChange={(e) => { clearErrors(); setData('people', e.target.checked ? page : []); }} />{t.selectAll}</label>
                    <ul className="max-h-80 divide-y divide-[var(--color-border)] overflow-y-auto">
                        {found.data.map((p) => (
                            <li key={p.person_id}><label className="flex items-center gap-2 py-2">
                                <input type="checkbox" checked={chosen.includes(p.person_id)} onChange={(e) => { clearErrors(); setData('people', e.target.checked ? [...chosen, p.person_id] : chosen.filter((x) => x !== p.person_id)); }} />
                                <span><Person p={p} /> <span className="muted"><Ltr>{p.phone}</Ltr></span></span>
                            </label></li>
                        ))}
                    </ul>
                    {errors.people && <p role="alert" className="text-[var(--color-error)]">{errors.people}</p>}
                    <button className="btn" disabled={processing || chosen.length === 0}>{t.registerChosen} ({chosen.length})</button>
                    <Pagination page={found} />
                </form>
            )}
        </div>
    );
}
