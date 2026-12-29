import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmDialog, Empty, Field, Ltr, Modal, Pagination, Select, UnitName } from '@/components/ui';
import { sessionName, text, useOptionList, type Options, type Values } from '@/components/records';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type Unit } from '@/lib/app';

type Rec = { kind: string; status: string; title: string | null; department_id: number | null; branch_id: number | null };
type Row = { id: number; full_name: string; full_name_latin: string | null; father_name: string | null; phone: string | null; city: Unit | null; records: Rec[] };
type Saved = { id: number; name: string; filters: Values };
const exportColumns = ['id', 'full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'mobile', 'whatsapp', 'landline', 'email', 'city', 'area', 'address', 'category', 'status', 'registration_no', 'admission_year', 'department', 'branch', 'course', 'class', 'session', 'designation'];
const exportDefault = ['full_name', 'father_name', 'mobile', 'category', 'status', 'registration_no', 'department', 'branch'];

type Props = { people: Paginated<Row>; filters: Values; options: Options & { cities: Unit[] }; saved: Saved[] };

const keys = ['search', 'category', 'status', 'department', 'branch', 'gender', 'course', 'class', 'session', 'city', 'admission_year', 'archived'];
const more = ['gender', 'course', 'class', 'session', 'city', 'admission_year', 'archived'];

export default function Index({ people, filters, options, saved }: Props) {
    const { t, can } = useApp();
    const list = useOptionList();
    const from = (f: Values) => Object.fromEntries(keys.map((k) => [k, text(f[k])])) as Values;
    const [form, setForm] = useState(from(filters));
    const [name, setName] = useState('');
    const [exporting, setExporting] = useState(false);
    const [chosen, setChosen] = useState(exportDefault);
    const [deleting, setDeleting] = useState<Saved | null>(null);
    const set = (change: Values) => setForm({ ...form, ...change });
    const clean = (f: Values) => Object.fromEntries(Object.entries(f).filter(([, v]) => v)) as Values;
    const visit = (f: Values) => router.get('/people', clean(f), { preserveState: true });
    const filtered = keys.some((k) => filters[k]);
    const units = new Map(options.departments.map((d) => [d.id, d]));
    const places = new Map(options.branches.map((b) => [b.id, b]));

    const sort = filters.sort ?? 'full_name';
    const direction = filters.direction ?? 'asc';
    const header = (column: string, label: string) => (
        <th aria-sort={sort === column ? (direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
            <button type="button" className="hover:underline" onClick={() => visit({ ...filters, sort: column, direction: sort === column && direction === 'asc' ? 'desc' : 'asc' })}>
                {label} {sort === column && <span aria-hidden>{direction === 'asc' ? '↑' : '↓'}</span>}
            </button>
        </th>
    );
    const select = (key: string, label: string, any: string, children: React.ReactNode) => (
        <Select label={label} value={form[key]} onChange={(e) => set({ [key]: e.target.value, ...(key === 'department' ? { course: '', class: '' } : key === 'course' ? { class: '' } : {}) })}>
            <option value="">{any}</option>{children}
        </Select>
    );
    const named = (map: Record<string, string>) => Object.entries(map).map(([k, v]) => <option key={k} value={k}>{v}</option>);

    return (
        <AppLayout title={t.people} actions={can('people.manage') && <Link href="/people/create" className="btn">{t.newPerson}</Link>}>
            <form role="search" className="card space-y-4 p-4" onSubmit={(e) => { e.preventDefault(); visit({ ...form, ...clean({ sort: filters.sort ?? '', direction: filters.direction ?? '' }) }); }}>
                <div className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="sm:col-span-2 lg:col-span-4">
                        <Field label={t.search} type="search" placeholder={t.searchPeople} value={form.search} onChange={(e) => set({ search: e.target.value })} />
                    </div>
                    {select('category', t.category, t.allCategories, named(t.categories))}
                    {select('status', t.status, t.allStatuses, named(t.statuses))}
                    {select('department', t.department, t.anyDepartment, list(options.departments, form.department))}
                    {select('branch', t.branch, t.anyBranch, list(options.branches, form.branch))}
                </div>
                <details open={more.some((k) => filters[k])}>
                    <summary className="link cursor-pointer">{t.moreFilters}</summary>
                    <div className="mt-3 grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {select('gender', t.gender, t.anyGender, named(t.genders))}
                        {select('course', t.course, t.anyCourse, list(options.courses.filter((c) => !form.department || String(c.department_id) === form.department), form.course))}
                        {select('class', t.class, t.anyClass, list(options.classes.filter((c) => !form.course || String(c.course_id) === form.course), form.class))}
                        {select('session', t.session, t.anySession, options.sessions.map((s) => <option key={s.id} value={s.id}>{sessionName(s)}</option>))}
                        {select('city', t.city, t.anyCity, list(options.cities, form.city))}
                        <Field label={t.admissionYear} type="number" min={1900} max={2200} value={form.admission_year} onChange={(e) => set({ admission_year: e.target.value })} />
                        {can('people.archive') && <label className="flex items-center gap-2"><input type="checkbox" checked={form.archived === '1'} onChange={(e) => set({ archived: e.target.checked ? '1' : '' })} />{t.archivedOnly}</label>}
                    </div>
                </details>
                <div className="flex flex-wrap gap-2">
                    <button className="btn">{t.apply}</button>
                    <button type="button" className="btn btn-outline" onClick={() => { setForm(from({})); visit({}); }}>{t.clear}</button>
                </div>
            </form>

            {(saved.length > 0 || filtered) && (
                <div className="card flex flex-wrap items-end gap-x-6 gap-y-3 p-4">
                    {saved.length > 0 && (
                        <div>
                            <p className="muted mb-1">{t.savedFilters}</p>
                            <ul className="flex flex-wrap gap-2">
                                {saved.map((s) => (
                                    <li key={s.id} className="badge">
                                        <button type="button" className="hover:underline" onClick={() => { setForm(from(s.filters)); visit(s.filters); }}><bdi>{s.name}</bdi></button>
                                        <button type="button" className="ms-2" aria-label={`${t.deleteFilter}: ${s.name}`} onClick={() => setDeleting(s)}>✕</button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {filtered && (
                        <form className="flex items-end gap-2" onSubmit={(e) => { e.preventDefault(); router.post('/saved-filters', { ...filters, name }, { preserveScroll: true, onSuccess: () => setName('') }); }}>
                            <Field label={t.filterName} required maxLength={80} value={name} onChange={(e) => setName(e.target.value)} />
                            <button className="btn btn-outline whitespace-nowrap">{t.saveFilter}</button>
                        </form>
                    )}
                </div>
            )}

            <section className="card overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                    <p aria-live="polite"><strong>{people.total}</strong> {t.found}</p>
                    {can('people.export') && people.total > 0 && <button type="button" className="btn btn-outline" onClick={() => setExporting(true)}>{t.exportExcel}</button>}
                </div>
                {people.data.length === 0 ? <Empty>{filtered ? t.noPeople : t.noPeopleYet}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr>{header('full_name', t.name)}{header('father_name', t.fatherName)}<th>{t.records}</th><th>{t.phone}</th><th>{t.city}</th></tr></thead>
                            <tbody>
                                {people.data.map((p) => (
                                    <tr key={p.id}>
                                        <td><Link className="link" href={`/people/${p.id}`}><bdi>{p.full_name}</bdi></Link>{p.full_name_latin && <><br /><span className="muted"><bdi>{p.full_name_latin}</bdi></span></>}</td>
                                        <td><bdi>{p.father_name}</bdi></td>
                                        <td className="min-w-64 space-y-1">
                                            {p.records.map((r, i) => (
                                                <div key={i}>
                                                    <span className={`badge ${r.status === 'active' ? '' : 'badge-off'}`}>{t.categories[r.kind]}: {t.statuses[r.status]}</span>{' '}
                                                    {r.title && <bdi>{r.title}</bdi>}
                                                    <span className="muted">
                                                        {r.title && (r.department_id || r.branch_id) && ' · '}
                                                        {r.department_id && units.has(r.department_id) && <UnitName unit={units.get(r.department_id)!} />}
                                                        {r.branch_id && places.has(r.branch_id) && <>{r.department_id && ' · '}<UnitName unit={places.get(r.branch_id)!} /></>}
                                                    </span>
                                                </div>
                                            ))}
                                        </td>
                                        <td className="whitespace-nowrap"><Ltr>{p.phone}</Ltr></td>
                                        <td>{p.city && <UnitName unit={p.city} />}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={people} />
            </section>
            {exporting && (
                <Modal title={`${t.exportExcel} (${people.total})`} onClose={() => setExporting(false)}>
                    <p className="muted mb-4">{t.exportHelp}</p>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {exportColumns.map((c) => (
                            <label key={c} className="flex items-center gap-2"><input type="checkbox" checked={chosen.includes(c)} onChange={(e) => setChosen(e.target.checked ? [...chosen, c] : chosen.filter((x) => x !== c))} />{t.importFields[c]}</label>
                        ))}
                    </div>
                    <div className="mt-5 flex justify-end gap-3">
                        <button type="button" className="btn btn-outline" onClick={() => setExporting(false)}>{t.cancel}</button>
                        {chosen.length > 0 && <a className="btn" href={`/people/export?${new URLSearchParams([...Object.entries(clean(filters)), ...chosen.map((c) => ['columns[]', c])])}`} onClick={() => setExporting(false)}>{t.download}</a>}
                    </div>
                </Modal>
            )}
            <ConfirmDialog open={!!deleting} title={t.deleteFilter} text={deleting?.name ?? ''} onClose={() => setDeleting(null)}
                onConfirm={() => router.delete(`/saved-filters/${deleting!.id}`, { preserveScroll: true, onFinish: () => setDeleting(null) })} />
        </AppLayout>
    );
}
