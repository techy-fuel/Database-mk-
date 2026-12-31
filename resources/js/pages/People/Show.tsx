import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState, type ReactNode } from 'react';
import { Card, ConfirmDialog, Field, Ltr, Select, TextArea, UnitName } from '@/components/ui';
import {
    AssociationFields, EmploymentFields, GraduationFields, PlacementFields, RecordDialog, StudentFields, emptyGraduation, pick, useOptionList, CountryOptions, GraduationYear, emptyAssociation, emptyEmployment, emptyPlacement, emptyStudent, sessionName, text, today,
    type FieldsProps, type Options, type Values,
} from '@/components/records';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type SharedProps, type Unit } from '@/lib/app';
import type { CustomField } from './Form';
import Messaging, { type MessagingData } from './Messaging';

type Id = number | null;
type Enrollment = { id: number; department_id: number; branch_id: number; course_id: Id; class_id: Id; academic_session_id: Id; starts_on: string; ends_on: string | null; end_reason: string | null };
type Student = { id: number; registration_no: string | null; admitted_on: string | null; admission_year: number | null; status: string; left_on: string | null; leaving_reason: string | null; manageable: boolean; enrollments: Enrollment[] };
type Job = { id: number; kind: string; designation: string; department_id: Id; branch_id: Id; joined_on: string | null; ended_on: string | null; private?: { previous_service: string | null; confidential_notes: string | null } | null };
type Association = { id: number; association_type: string; department_id: Id; branch_id: Id; starts_on: string | null; ended_on: string | null };
type Contact = { id: number; type: string; value_normalized: string; belongs_to: string; is_primary: boolean; is_valid: boolean };
type Graduation = { id: number; student_record_id: Id; department_id: number; branch_id: Id; course_id: Id; graduation_year: Id; hijri_year: Id; certificate_no: string | null };
type Engagement = { id: number; type: string; occurred_on: string; note: string; by: string | null };
type Profile = { occupation?: string | null; organisation?: string | null; country?: string | null };
type Props = {
    graduations: Graduation[];
    alumni: { profile: Profile; engagements: Engagement[] } | null;
    events: { id: number; title: string; status: string; attendance: string; starts_at: string }[];
    messaging: MessagingData;
    countries: string[];
    cities: Unit[];
    person: {
        id: number; full_name: string; full_name_latin: string | null; father_name: string | null; gender: string | null; date_of_birth: string | null;
        area: string | null; address: string | null; notes: string | null; city: Unit | null; has_photo: boolean; archived: boolean;
        contacts: Contact[]; guardians: { id: number; guardian_name: string; relation: string }[]; custom: Values;
    };
    students: Student[];
    jobs: Job[];
    associations: Association[];
    fields: CustomField[];
    options: Options;
    manageable: boolean;
    merges: { id: number; name: string; number: number; at: string }[];
};
type Dialog =
    | { kind: 'student' | 'move' | 'status'; student: Student }
    | { kind: 'addStudent' | 'addJob' | 'addAssociation' | 'addGraduation' | 'profile' | 'addEngagement' | 'archive' | 'removePhoto' }
    | { kind: 'graduation' | 'removeGraduation'; graduation: Graduation }
    | { kind: 'removeEngagement'; id: number }
    | { kind: 'undo'; merge: number }
    | { kind: 'job'; job: Job }
    | { kind: 'association'; association: Association };

export default function Show({ person, students, jobs, associations, fields, options, manageable, merges, graduations, alumni, events, messaging, countries, cities }: Props) {
    const { t, day, hijri, can, locale, moment, country } = useApp();
    const { errors } = usePage<SharedProps>().props;
    const list = useOptionList();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const url = `/people/${person.id}`;
    const close = () => setDialog(null);

    const unit = (list: Unit[], id: Id) => {
        const found = list.find((u) => u.id === id);

        return found ? <UnitName unit={found} /> : null;
    };
    const place = (r: { department_id: Id; branch_id: Id }) => <>{unit(options.departments, r.department_id)}{r.department_id && r.branch_id && ' · '}{unit(options.branches, r.branch_id)}</>;
    const both = (value: string | null) => (value ? <>{day(value)} <span className="muted">({hijri(value)})</span></> : '—');
    const period = (from: string | null, to: string | null) => (from || to) && <p className="muted">{day(from)} – {to ? day(to) : t.now}</p>;
    const status = (value: string) => <span className={`badge ${value === 'active' ? '' : 'badge-off'}`}>{t.statuses[value] ?? t.movedAway}</span>;
    const addButton = (kind: 'addStudent' | 'addJob' | 'addAssociation' | 'addGraduation' | 'addEngagement', label: string) => manageable && <button type="button" className="btn btn-outline mt-3" onClick={() => setDialog({ kind })}>{label}</button>;

    const details: [string, ReactNode][] = [
        [t.latinName, person.full_name_latin && <Ltr>{person.full_name_latin}</Ltr>],
        [t.fatherName, person.father_name && <bdi>{person.father_name}</bdi>],
        [t.gender, person.gender && t.genders[person.gender]],
        [t.dateOfBirth, person.date_of_birth && both(person.date_of_birth)],
        [t.city, person.city && <UnitName unit={person.city} />],
        [t.area, person.area && <bdi>{person.area}</bdi>],
        [t.address, person.address && <bdi>{person.address}</bdi>],
        ...fields.filter((f) => person.custom[f.id] !== undefined).map((f): [string, ReactNode] => {
            const value = person.custom[f.id];

            return [(locale === 'en' ? f.name_en || f.name_ur : f.name_ur || f.name_en) ?? '', f.data_type === 'boolean' ? (value === '1' ? t.yes : t.no) : f.data_type === 'date' ? both(value) : <bdi>{value}</bdi>];
        }),
        [t.notes, person.notes && <bdi className="whitespace-pre-wrap">{person.notes}</bdi>],
    ];

    return (
        <AppLayout title={person.full_name} actions={(
            <div className="flex flex-wrap gap-2">
                <Link href="/people" className="btn btn-outline">{t.back}</Link>
                {manageable && <Link href={`${url}/edit`} className="btn">{t.editPerson}</Link>}
            </div>
        )}>
            {person.archived && (
                <div className="notice notice-warning flex flex-wrap items-center justify-between gap-3">
                    <span>! {t.archivedNotice}</span>
                    <button type="button" className="btn" onClick={() => router.put(`${url}/restore`)}>{t.restore}</button>
                </div>
            )}
            {errors.graduation && <p role="alert" className="notice notice-error">{errors.graduation}</p>}
            {!person.archived && !manageable && can('people.manage') && <p className="notice">{t.readOnly}</p>}

            <Card title={t.personal}>
                <div className="flex flex-col gap-6 sm:flex-row">
                    <Photo person={person} manageable={manageable} onRemove={() => setDialog({ kind: 'removePhoto' })} />
                    <dl className="grid flex-1 content-start gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                        {details.map(([label, value], i) => <div key={i} className="sm:contents"><dt className="muted">{label}</dt><dd className="break-words">{value || <span className="muted">—</span>}</dd></div>)}
                    </dl>
                </div>
                <p className="muted mt-4 text-sm">{t.calendarNote}</p>
            </Card>

            <div className="grid gap-5 md:grid-cols-2">
                <Card title={t.contacts}>
                    {person.contacts.length === 0 ? <p className="muted">{t.noContacts}</p> : (
                        <ul className="divide-y divide-[var(--color-border)]">
                            {person.contacts.map((c) => (
                                <li key={c.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                                    <a className="link" href={`${c.type === 'email' ? 'mailto' : 'tel'}:${c.value_normalized}`}><Ltr>{c.value_normalized}</Ltr></a>
                                    <span className="muted">{t.contactTypes[c.type]} · {t.owners[c.belongs_to]}</span>
                                    {c.is_primary && <span className="badge">{t.mainContact}</span>}
                                    {!c.is_valid && <span className="badge badge-off">{t.invalidContact}</span>}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                <Card title={t.guardians}>
                    {person.guardians.length === 0 ? <p className="muted">{t.noGuardians}</p> : <ul>{person.guardians.map((g) => <li key={g.id} className="py-1"><bdi>{g.guardian_name}</bdi> <span className="muted">(<bdi>{g.relation}</bdi>)</span></li>)}</ul>}
                </Card>
            </div>

            <Card title={t.studentRecords}>
                {students.length === 0 && <p className="muted">{t.noRecords}</p>}
                <div className="space-y-6">
                    {students.map((s) => (
                        <article key={s.id} className="space-y-3">
                            <div className="flex flex-wrap items-center gap-x-6 gap-y-2">
                                {status(s.status)}
                                <span><span className="muted">{t.registrationNo}:</span> <Ltr>{s.registration_no ?? '—'}</Ltr></span>
                                <span><span className="muted">{t.admissionYear}:</span> {s.admission_year ?? '—'}</span>
                                {s.admitted_on && <span><span className="muted">{t.admittedOn}:</span> {both(s.admitted_on)}</span>}
                                {s.leaving_reason && <span><span className="muted">{t.leavingReason}:</span> <bdi>{s.leaving_reason}</bdi></span>}
                            </div>
                            <div className="relative overflow-x-auto">
                                <table className="table" aria-label={t.history}>
                                    <thead><tr><th>{t.from}</th><th>{t.until}</th><th>{t.department}</th><th>{t.course}</th><th>{t.session}</th></tr></thead>
                                    <tbody>
                                        {s.enrollments.map((e) => {
                                            const session = options.sessions.find((x) => x.id === e.academic_session_id);

                                            return (
                                                <tr key={e.id}>
                                                    <td className="whitespace-nowrap">{day(e.starts_on)}</td>
                                                    <td className="whitespace-nowrap">{e.ends_on ? <>{day(e.ends_on)}<br /><span className="muted">{t.endReasons[e.end_reason ?? '']}</span></> : t.now}</td>
                                                    <td>{place(e)}</td>
                                                    <td>{unit(options.courses, e.course_id) ?? '—'}{e.class_id && <> · {unit(options.classes, e.class_id)}</>}</td>
                                                    <td>{session ? <bdi>{sessionName(session)}</bdi> : '—'}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            {s.manageable && (
                                <div className="flex flex-wrap gap-2">
                                    {['active', 'suspended'].includes(s.status) && <button type="button" className="btn btn-outline" onClick={() => setDialog({ kind: 'move', student: s })}>{t.move}</button>}
                                    <button type="button" className="btn btn-outline" onClick={() => setDialog({ kind: 'status', student: s })}>{t.changeStatus}</button>
                                    <button type="button" className="btn btn-outline" onClick={() => setDialog({ kind: 'student', student: s })}>{t.editRecord}</button>
                                </div>
                            )}
                        </article>
                    ))}
                </div>
                {addButton('addStudent', t.addStudent)}
            </Card>

            <Card title={t.graduations}>
                {graduations.length === 0 && <p className="muted">{t.noRecords}</p>}
                <ul className="divide-y divide-[var(--color-border)]">
                    {graduations.map((g) => (
                        <li key={g.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                            <span className="badge"><GraduationYear graduation={g} /></span>
                            <span>{place(g)}{g.course_id && <> · {unit(options.courses, g.course_id)}</>}</span>
                            {g.certificate_no && <span><span className="muted">{t.certificateNo}:</span> <bdi>{g.certificate_no}</bdi></span>}
                            {g.student_record_id && <span className="muted">{t.fromStudentRecord}</span>}
                            {manageable && <button type="button" className="link" aria-label={`${t.editRecord}: ${g.graduation_year ?? g.hijri_year}`} onClick={() => setDialog({ kind: 'graduation', graduation: g })}>{t.editRecord}</button>}
                            {manageable && !g.student_record_id && <button type="button" className="link" onClick={() => setDialog({ kind: 'removeGraduation', graduation: g })}>{t.remove}</button>}
                        </li>
                    ))}
                </ul>
                {addButton('addGraduation', t.addGraduation)}
            </Card>

            {alumni && (
                <div className="grid items-start gap-5 md:grid-cols-2">
                    <Card title={t.alumniProfile}>
                        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                            {([[t.occupation, alumni.profile.occupation], [t.organisationName, alumni.profile.organisation], [t.city, person.city && <UnitName unit={person.city} />], [t.country, alumni.profile.country && country(alumni.profile.country)]] as [string, ReactNode][])
                                .map(([label, value]) => <div key={label} className="sm:contents"><dt className="muted">{label}</dt><dd><bdi>{value || '—'}</bdi></dd></div>)}
                        </dl>
                        {manageable && <button type="button" className="btn btn-outline mt-3" onClick={() => setDialog({ kind: 'profile' })}>{t.editProfile}</button>}
                    </Card>
                    <Card title={t.engagement}>
                        {alumni.engagements.length === 0 && <p className="muted">{t.noEngagement}</p>}
                        <ul className="divide-y divide-[var(--color-border)]">
                            {alumni.engagements.map((e) => (
                                <li key={e.id} className="py-2">
                                    <span className="muted">{day(e.occurred_on)} · {t.engagementTypes[e.type]}{e.by && <> · <bdi>{e.by}</bdi></>}</span>
                                    <p className="break-words whitespace-pre-wrap"><bdi>{e.note}</bdi></p>
                                    {manageable && <button type="button" className="link" aria-label={`${t.removeEntry}: ${day(e.occurred_on)}`} onClick={() => setDialog({ kind: 'removeEngagement', id: e.id })}>{t.remove}</button>}
                                </li>
                            ))}
                        </ul>
                        {addButton('addEngagement', t.addEngagement)}
                    </Card>
                </div>
            )}

            <Messaging url={`/people/${person.id}`} data={messaging} manageable={manageable} />

            {events.length > 0 && (
                <Card title={t.events_}>
                    <ul className="divide-y divide-[var(--color-border)]">
                        {events.map((e) => (
                            <li key={e.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                <Link className="link" href={`/events/${e.id}`}><bdi>{e.title}</bdi></Link>
                                <span className="muted">{moment(e.starts_at)}</span>
                                <span className={`badge ${e.attendance === 'present' ? '' : 'badge-off'}`}>{e.status === 'cancelled' ? t.eventStatuses.cancelled : `${t.attendance}: ${t.attendances[e.attendance]}`}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            <Card title={t.employment}>
                {jobs.length === 0 && <p className="muted">{t.noRecords}</p>}
                <ul className="divide-y divide-[var(--color-border)]">
                    {jobs.map((j) => (
                        <li key={j.id} className="space-y-1 py-3">
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">{status(j.ended_on ? 'left' : 'active')}<strong><bdi>{j.designation}</bdi></strong><span>{t.categories[j.kind]}</span><span className="muted">{place(j)}</span></div>
                            {period(j.joined_on, j.ended_on)}
                            {j.private?.previous_service && <p><span className="muted">{t.previousService}:</span> <bdi className="whitespace-pre-wrap">{j.private.previous_service}</bdi></p>}
                            {j.private?.confidential_notes && <p><span className="muted">{t.confidentialNotes}:</span> <bdi className="whitespace-pre-wrap">{j.private.confidential_notes}</bdi></p>}
                            {manageable && <button type="button" className="link" aria-label={`${t.editRecord}: ${j.designation}`} onClick={() => setDialog({ kind: 'job', job: j })}>{t.editRecord}</button>}
                        </li>
                    ))}
                </ul>
                {addButton('addJob', t.addEmployment)}
            </Card>

            <Card title={t.associations}>
                {associations.length === 0 && <p className="muted">{t.noRecords}</p>}
                <ul className="divide-y divide-[var(--color-border)]">
                    {associations.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3">
                            {status(a.ended_on ? 'left' : 'active')}<strong><bdi>{a.association_type}</bdi></strong><span className="muted">{place(a)}</span>
                            {period(a.starts_on, a.ended_on)}
                            {manageable && <button type="button" className="link" aria-label={`${t.editRecord}: ${a.association_type}`} onClick={() => setDialog({ kind: 'association', association: a })}>{t.editRecord}</button>}
                        </li>
                    ))}
                </ul>
                {addButton('addAssociation', t.addAssociation)}
            </Card>

            {merges.length > 0 && (
                <Card title={t.mergedFrom}>
                    <ul className="divide-y divide-[var(--color-border)]">
                        {merges.map((m) => (
                            <li key={m.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                                <bdi>{m.name}</bdi><span className="muted">#{m.number} · {day(m.at)}</span>
                                <button type="button" className="link" onClick={() => setDialog({ kind: 'undo', merge: m.id })}>{t.undoMerge}</button>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {manageable && can('people.archive') && <button type="button" className="btn btn-danger" onClick={() => setDialog({ kind: 'archive' })}>{t.archive}</button>}

            {dialog?.kind === 'addStudent' && (
                <RecordDialog title={t.addStudent} url={`${url}/students`} initial={{ ...emptyStudent, ...emptyPlacement(options) }} onClose={close}>
                    {(p) => <><StudentFields {...p} /><PlacementFields {...p} options={options} /><StartField {...p} /></>}
                </RecordDialog>
            )}
            {dialog?.kind === 'student' && (
                <RecordDialog title={t.editRecord} url={`${url}/students/${dialog.student.id}`} method="put" initial={pick(emptyStudent, dialog.student)} onClose={close}>
                    {(p) => <StudentFields {...p} />}
                </RecordDialog>
            )}
            {dialog?.kind === 'move' && (
                <RecordDialog title={t.move} url={`${url}/students/${dialog.student.id}/move`} initial={{ reason: '', ...pick(emptyPlacement(options), dialog.student.enrollments[0]), starts_on: today() }} onClose={close}>
                    {(p) => (
                        <>
                            <div className="md:col-span-2">
                                <Select label={t.moveReason} required value={p.data.reason} error={p.errors.reason} onChange={(e) => p.set({ reason: e.target.value, starts_on: e.target.value === 'correction' ? dialog.student.enrollments[0].starts_on : today() })}>
                                    <option value="">{t.choose}</option>{Object.entries(t.moveReasons).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                </Select>
                            </div>
                            <PlacementFields {...p} options={options} /><StartField {...p} />
                        </>
                    )}
                </RecordDialog>
            )}
            {dialog?.kind === 'status' && (
                <RecordDialog title={t.changeStatus} url={`${url}/students/${dialog.student.id}/status`} method="put" initial={{ status: dialog.student.status, date: dialog.student.left_on ?? today(), leaving_reason: text(dialog.student.leaving_reason) }} onClose={close}>
                    {(p) => (
                        <>
                            <Select label={t.status} value={p.data.status} error={p.errors.status} onChange={(e) => p.set({ status: e.target.value })}>{Object.entries(t.statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                            {['graduated', 'left'].includes(p.data.status) ? (
                                <>
                                    <Field label={t.date} type="date" required value={p.data.date} error={p.errors.date} onChange={(e) => p.set({ date: e.target.value })} />
                                    {p.data.status === 'left' && <Field label={t.leavingReason} dir="auto" value={p.data.leaving_reason} error={p.errors.leaving_reason} onChange={(e) => p.set({ leaving_reason: e.target.value })} />}
                                </>
                            ) : ['graduated', 'left'].includes(dialog.student.status) && <p className="notice notice-warning md:col-span-2">! {t.reopenHelp}</p>}
                        </>
                    )}
                </RecordDialog>
            )}
            {(dialog?.kind === 'addJob' || dialog?.kind === 'job') && (
                <RecordDialog title={dialog.kind === 'job' ? t.editRecord : t.addEmployment} url={`${url}/employment${dialog.kind === 'job' ? `/${dialog.job.id}` : ''}`} method={dialog.kind === 'job' ? 'put' : 'post'} onClose={close}
                    initial={dialog.kind === 'job' ? pick({ ...emptyEmployment, department_id: '', branch_id: '' }, { ...dialog.job, ...dialog.job.private }) : { ...emptyEmployment, department_id: '', branch_id: '' }}>
                    {(p) => <EmploymentFields {...p} options={options} />}
                </RecordDialog>
            )}
            {(dialog?.kind === 'addAssociation' || dialog?.kind === 'association') && (
                <RecordDialog title={dialog.kind === 'association' ? t.editRecord : t.addAssociation} url={`${url}/associations${dialog.kind === 'association' ? `/${dialog.association.id}` : ''}`} method={dialog.kind === 'association' ? 'put' : 'post'} onClose={close}
                    initial={pick({ ...emptyAssociation, department_id: '', branch_id: '' }, dialog.kind === 'association' ? dialog.association : {})}>
                    {(p) => <AssociationFields {...p} options={options} />}
                </RecordDialog>
            )}
            {(dialog?.kind === 'addGraduation' || dialog?.kind === 'graduation') && (
                <RecordDialog title={dialog.kind === 'graduation' ? t.editRecord : t.addGraduation} url={`${url}/graduations${dialog.kind === 'graduation' ? `/${dialog.graduation.id}` : ''}`} method={dialog.kind === 'graduation' ? 'put' : 'post'} onClose={close}
                    initial={pick(emptyGraduation, dialog.kind === 'graduation' ? dialog.graduation : {})}>
                    {(p) => <GraduationFields {...p} options={options} linked={dialog.kind === 'graduation' && !!dialog.graduation.student_record_id} />}
                </RecordDialog>
            )}
            {dialog?.kind === 'profile' && alumni && (
                <RecordDialog title={t.alumniProfile} url={`${url}/alumni`} method="put" initial={{ ...pick({ occupation: '', organisation: '', country: '' }, alumni.profile), city_id: text(person.city?.id) }} onClose={close}>
                    {(p) => (
                        <>
                            <Field label={t.occupation} dir="auto" maxLength={255} value={p.data.occupation} error={p.errors.occupation} onChange={(e) => p.set({ occupation: e.target.value })} />
                            <Field label={t.organisationName} dir="auto" maxLength={255} value={p.data.organisation} error={p.errors.organisation} onChange={(e) => p.set({ organisation: e.target.value })} />
                            <Select label={t.city} value={p.data.city_id} error={p.errors.city_id} onChange={(e) => p.set({ city_id: e.target.value })}><option value="">{t.notSet}</option>{list(cities, p.data.city_id)}</Select>
                            <Select label={t.country} value={p.data.country} error={p.errors.country} onChange={(e) => p.set({ country: e.target.value })}><option value="">{t.notSet}</option><CountryOptions codes={countries} /></Select>
                        </>
                    )}
                </RecordDialog>
            )}
            {dialog?.kind === 'addEngagement' && (
                <RecordDialog title={t.addEngagement} url={`${url}/engagements`} initial={{ type: 'call', occurred_on: today(), note: '' }} onClose={close}>
                    {(p) => (
                        <>
                            <Select label={t.contactType} value={p.data.type} error={p.errors.type} onChange={(e) => p.set({ type: e.target.value })}>{Object.entries(t.engagementTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                            <Field label={t.date} type="date" required value={p.data.occurred_on} error={p.errors.occurred_on} onChange={(e) => p.set({ occurred_on: e.target.value })} />
                            <div className="md:col-span-2"><TextArea label={t.note} required dir="auto" maxLength={1000} help={t.engagementHelp} value={p.data.note} error={p.errors.note} onChange={(e) => p.set({ note: e.target.value })} /></div>
                        </>
                    )}
                </RecordDialog>
            )}
            <ConfirmDialog open={dialog?.kind === 'removeGraduation'} danger title={t.removeGraduation} text={t.removeGraduationText} onClose={close} onConfirm={() => dialog?.kind === 'removeGraduation' && router.delete(`${url}/graduations/${dialog.graduation.id}`, { preserveScroll: true, onFinish: close })} />
            <ConfirmDialog open={dialog?.kind === 'removeEngagement'} danger title={t.removeEntry} text={t.removeEntryText} onClose={close} onConfirm={() => dialog?.kind === 'removeEngagement' && router.delete(`${url}/engagements/${dialog.id}`, { preserveScroll: true, onFinish: close })} />
            <ConfirmDialog open={dialog?.kind === 'undo'} title={t.undoMerge} text={t.undoMergeText} onClose={close} onConfirm={() => dialog?.kind === 'undo' && router.post(`/merges/${dialog.merge}/undo`, {}, { preserveScroll: true, onFinish: close })} />
            <ConfirmDialog open={dialog?.kind === 'archive'} danger title={t.archive} text={t.archiveText} onClose={close} onConfirm={() => router.delete(url)} />
            <ConfirmDialog open={dialog?.kind === 'removePhoto'} danger title={t.removePhoto} text={t.photoText} onClose={close} onConfirm={() => router.delete(`${url}/photo`, { preserveScroll: true, onFinish: close })} />
        </AppLayout>
    );
}

function StartField({ data, set, errors }: FieldsProps) {
    const { t } = useApp();

    return <Field label={t.startsOn} type="date" required value={data.starts_on} error={errors.starts_on} onChange={(e) => set({ starts_on: e.target.value })} />;
}

function Photo({ person, manageable, onRemove }: { person: Props['person']; manageable: boolean; onRemove: () => void }) {
    const { t } = useApp();
    const input = useRef<HTMLInputElement>(null);
    const [version, setVersion] = useState(0);
    const form = useForm<{ photo: File | null }>({ photo: null });
    const upload = (photo: File) => {
        form.transform(() => ({ photo }));
        form.post(`/people/${person.id}/photo`, { preserveScroll: true, forceFormData: true, onSuccess: () => setVersion(version + 1) });
    };

    return (
        <div className="w-40 shrink-0 space-y-2">
            {person.has_photo
                ? <img src={`/people/${person.id}/photo?v=${version}`} alt={`${t.photoOf} ${person.full_name}`} className="w-40 rounded-[var(--radius-md)] border border-[var(--color-border)]" />
                : <div className="muted flex h-40 items-center justify-center rounded-[var(--radius-md)] border border-dashed border-[var(--color-border-input)]">{t.photo}: {t.none}</div>}
            {manageable && (
                <>
                    <input ref={input} type="file" accept="image/jpeg,image/png,image/webp" className="hidden" aria-label={t.uploadPhoto} onChange={(e) => { if (e.target.files?.[0]) upload(e.target.files[0]); e.target.value = ''; }} />
                    <button type="button" className="btn btn-outline w-full" disabled={form.processing} onClick={() => input.current?.click()}>{form.processing ? t.saving : t.uploadPhoto}</button>
                    <p className="muted text-sm">{t.photoHelp}</p>
                    {person.has_photo && <button type="button" className="link" onClick={onRemove}>{t.removePhoto}</button>}
                    {form.errors.photo && <p role="alert" className="text-[var(--color-error)]">{form.errors.photo}</p>}
                </>
            )}
        </div>
    );
}
