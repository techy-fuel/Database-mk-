import { Link, router } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import ExportDialog from '@/components/ExportDialog';
import { CountryOptions, GraduationYear, text, useOptionList, type Options, type Values } from '@/components/records';
import { Empty, Field, Ltr, Pagination, Select, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated, type Unit } from '@/lib/app';

type Graduation = { id: number; department_id: number; branch_id: number | null; course_id: number | null; graduation_year: number | null; hijri_year: number | null };
type Row = {
    id: number; full_name: string; full_name_latin: string | null; father_name: string | null; phone: string | null; city: Unit | null;
    profile: { occupation: string | null; organisation: string | null; country: string | null } | null; graduations: Graduation[];
};
type Props = { people: Paginated<Row>; filters: Values; options: Options & { cities: Unit[] }; countries: string[] };

const keys = ['search', 'graduation_year', 'department', 'branch', 'course', 'occupation', 'city', 'country'];

export default function Index({ people, filters, options, countries }: Props) {
    const { t, can, country } = useApp();
    const list = useOptionList();
    const from = (f: Values) => Object.fromEntries(keys.map((k) => [k, text(f[k])])) as Values;
    const [form, setForm] = useState(from(filters));
    const [exporting, setExporting] = useState(false);
    const set = (change: Values) => setForm({ ...form, ...change });
    const clean = (f: Values) => Object.fromEntries(Object.entries(f).filter(([, v]) => v)) as Values;
    const visit = (f: Values) => router.get('/alumni', clean(f), { preserveState: true });
    const filtered = keys.some((k) => filters[k]);
    const name = (units: Unit[], id: number | null) => {
        const found = units.find((u) => u.id === id);

        return found && <UnitName unit={found} />;
    };
    const select = (key: string, label: string, any: string, children: ReactNode) => (
        <Select label={label} value={form[key]} onChange={(e) => set({ [key]: e.target.value, ...(key === 'department' ? { course: '' } : {}) })}><option value="">{any}</option>{children}</Select>
    );

    return (
        <AppLayout title={t.alumni}>
            <form role="search" className="card space-y-4 p-4" onSubmit={(e) => { e.preventDefault(); visit(form); }}>
                <Field label={t.search} type="search" placeholder={t.searchPeople} value={form.search} onChange={(e) => set({ search: e.target.value })} />
                <div className="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Field label={`${t.graduationYear} (${t.yearFilterHelp})`} type="number" min={1300} max={2200} value={form.graduation_year} onChange={(e) => set({ graduation_year: e.target.value })} />
                    {select('department', t.department, t.anyDepartment, list(options.departments, form.department))}
                    {select('course', t.course, t.anyCourse, list(options.courses.filter((c) => !form.department || String(c.department_id) === form.department), form.course))}
                    {select('branch', t.branch, t.anyBranch, list(options.branches, form.branch))}
                    <Field label={t.occupationSearch} dir="auto" value={form.occupation} onChange={(e) => set({ occupation: e.target.value })} />
                    {select('city', t.city, t.anyCity, list(options.cities, form.city))}
                    {select('country', t.country, t.anyCountry, <CountryOptions codes={countries} />)}
                </div>
                <div className="flex flex-wrap gap-2">
                    <button className="btn">{t.apply}</button>
                    <button type="button" className="btn btn-outline" onClick={() => { setForm(from({})); visit({}); }}>{t.clear}</button>
                </div>
            </form>

            <section className="card overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                    <p aria-live="polite"><strong>{people.total}</strong> {t.found}</p>
                    {can('people.export') && people.total > 0 && <button type="button" className="btn btn-outline" onClick={() => setExporting(true)}>{t.exportExcel}</button>}
                </div>
                {people.data.length === 0 ? <Empty>{filtered ? t.noAlumni : t.noAlumniYet}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.name}</th><th>{t.graduations}</th><th>{t.occupation}</th><th>{t.city}</th><th>{t.phone}</th></tr></thead>
                            <tbody>
                                {people.data.map((p) => (
                                    <tr key={p.id}>
                                        <td><Link className="link" href={`/people/${p.id}`}><bdi>{p.full_name}</bdi></Link>{p.father_name && <><br /><span className="muted"><bdi>{p.father_name}</bdi></span></>}</td>
                                        <td className="min-w-56 space-y-1">{p.graduations.map((g) => (
                                            <div key={g.id}><span className="badge"><GraduationYear graduation={g} /></span> {name(options.departments, g.department_id)}{g.course_id && <span className="muted"> · {name(options.courses, g.course_id)}</span>}</div>
                                        ))}</td>
                                        <td><bdi>{p.profile?.occupation ?? '—'}</bdi>{p.profile?.organisation && <><br /><span className="muted"><bdi>{p.profile.organisation}</bdi></span></>}</td>
                                        <td>{p.city ? <UnitName unit={p.city} /> : !p.profile?.country && '—'}{p.profile?.country && <>{p.city && <br />}<span className="muted">{country(p.profile.country)}</span></>}</td>
                                        <td className="whitespace-nowrap"><Ltr>{p.phone}</Ltr></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={people} />
            </section>
            {exporting && <ExportDialog total={people.total} filters={{ ...clean(filters), category: 'graduate' }} also={['graduation_year', 'occupation', 'city', 'country']} onClose={() => setExporting(false)} />}
        </AppLayout>
    );
}
