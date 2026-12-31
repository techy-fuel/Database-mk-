import { router, useForm } from '@inertiajs/react';
import { Card, Field, Select, Submit } from '@/components/ui';
import { PlacementFields, text, type Options, type Values } from '@/components/records';
import { useApp } from '@/lib/app';

export type MappingData = {
    sheets: string[]; sheet: number; header_row: number; kind: string; headings: string[]; sample: { number: number; cells: string[] }[];
    columns: (string | null)[]; fields: string[]; repeatable: string[]; options: Options;
};
export type ImportOptions = { date_order?: string; add_cities?: boolean; defaults?: Values; empty_rows?: number; columns?: (string | null)[]; kind?: string } | null;

const blank = { department_id: '', branch_id: '', course_id: '', class_id: '', academic_session_id: '', starts_on: '', ended_on: '', gender: '', status: '', designation: '', association_type: '', graduation_year: '' };

export default function Mapping({ id, mapping, saved, label }: { id: number; mapping: MappingData; saved: ImportOptions; label: (field: string) => string }) {
    const { t } = useApp();
    const { kind, sheet, header_row } = mapping;
    const { data, setData, transform, post, processing, errors } = useForm({
        columns: mapping.columns,
        date_order: saved?.date_order ?? 'dmy',
        add_cities: saved?.add_cities ?? false,
        defaults: Object.fromEntries(Object.entries(blank).map(([k, v]) => [k, text(saved?.defaults?.[k] ?? v)])) as Values,
    });
    const problems = errors as Record<string, string>;
    const defaults = data.defaults;
    const set = (change: Values) => setData('defaults', { ...defaults, ...change });
    const reload = (change: object) => router.get(`/imports/${id}`, { mapping: 1, kind, sheet, header_row, ...change }, { preserveScroll: true });
    const under = Object.fromEntries(Object.entries(problems).filter(([k]) => k.startsWith('defaults.')).map(([k, v]) => [k.slice(9), v]));
    const student = kind === 'student';
    const mapped = (field: string) => data.columns.includes(field);
    const examples = (i: number) => mapping.sample.filter((r) => r.number > header_row && r.cells[i]).slice(0, 3).map((r) => r.cells[i]);

    transform((form) => ({ ...form, kind, sheet, header_row }));

    return (
        <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); post(`/imports/${id}/check`); }}>
            <Card title={t.mapTitle}>
                <div className="grid gap-4 sm:grid-cols-3">
                    <Select label={t.fileHolds} value={kind} onChange={(e) => reload({ kind: e.target.value })}>
                        {Object.entries(t.categories).filter(([k]) => k !== 'former').map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </Select>
                    <Select label={t.sheet} value={sheet} onChange={(e) => router.get(`/imports/${id}`, { mapping: 1, kind, sheet: e.target.value })}>
                        {mapping.sheets.map((name, i) => <option key={i} value={i}>{name || i + 1}</option>)}
                    </Select>
                    <Select label={t.headerRow} value={header_row} onChange={(e) => reload({ header_row: e.target.value })}>
                        <option value={0}>{t.noHeader}</option>
                        {mapping.sample.map((r) => <option key={r.number} value={r.number}>{r.number}: {r.cells.filter(Boolean).slice(0, 4).join(' | ').slice(0, 60)}</option>)}
                    </Select>
                </div>
            </Card>

            <section className="card overflow-hidden">
                <div className="p-5">
                    <h2 className="mb-2">{t.columnsTitle}</h2>
                    <p className="muted">{t.columnsHelp}</p>
                    {problems.columns && <p role="alert" className="notice notice-error mt-3">{problems.columns}</p>}
                </div>
                <div className="relative overflow-x-auto">
                    <table className="table">
                        <thead><tr><th>{t.column}</th><th>{t.examples}</th><th>{t.saveAs}</th></tr></thead>
                        <tbody>{mapping.headings.map((heading, i) => {
                            const name = heading || `${t.column} ${i + 1}`;

                            return (
                                <tr key={i}>
                                    <td><bdi>{name}</bdi></td>
                                    <td className="muted">{examples(i).map((v, n) => <div key={n} className="max-w-60 truncate"><bdi>{v}</bdi></div>)}</td>
                                    <td>
                                        <select className="field min-w-44" aria-label={`${t.saveAs}: ${name}`} value={data.columns[i] ?? ''} aria-invalid={!!problems[`columns.${i}`]}
                                            onChange={(e) => setData('columns', data.columns.map((c, n) => (n === i ? e.target.value || null : c)))}>
                                            <option value="">{t.leaveOut}</option>
                                            {mapping.fields.map((f) => <option key={f} value={f} disabled={f !== data.columns[i] && mapped(f) && !mapping.repeatable.includes(f)}>{label(f)}</option>)}
                                        </select>
                                    </td>
                                </tr>
                            );
                        })}</tbody>
                    </table>
                </div>
            </section>

            <Card title={t.sameForAll}>
                <p className="muted mb-4">{t.sameForAllHelp}</p>
                <div className="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <PlacementFields data={defaults} set={set} errors={under} options={mapping.options} optional />
                    {student && (
                        <Select label={t.status} value={defaults.status} required error={under.status} onChange={(e) => set({ status: e.target.value })}>
                            <option value="">{t.choose}</option>
                            {Object.entries(t.statuses).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </Select>
                    )}
                    {(kind === 'teacher' || kind === 'staff') && <Field label={t.importFields.designation} value={defaults.designation} error={under.designation} maxLength={255} onChange={(e) => set({ designation: e.target.value })} />}
                    {kind === 'associated' && <Field label={t.importFields.association_type} value={defaults.association_type} error={under.association_type} maxLength={100} onChange={(e) => set({ association_type: e.target.value })} />}
                    {kind === 'graduate' ? <Field label={`${t.graduationYear} (${t.yearFilterHelp})`} type="number" min={1300} max={2200} value={defaults.graduation_year} error={under.graduation_year} onChange={(e) => set({ graduation_year: e.target.value })} /> : <><Field label={t.startedOn} type="date" value={defaults.starts_on} error={under.starts_on} onChange={(e) => set({ starts_on: e.target.value })} />
                    <Field label={t.endedOn} type="date" value={defaults.ended_on} error={under.ended_on} onChange={(e) => set({ ended_on: e.target.value })} /></>}
                    <Select label={t.gender} value={defaults.gender} error={under.gender} onChange={(e) => set({ gender: e.target.value })}>
                        <option value="">{t.none}</option>{Object.entries(t.genders).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </Select>
                    <Select label={t.dateOrder} value={data.date_order} onChange={(e) => setData('date_order', e.target.value)}>
                        <option value="dmy">{t.dmy}</option><option value="mdy">{t.mdy}</option>
                    </Select>
                </div>
                <label className="mt-4 flex items-center gap-2"><input type="checkbox" checked={data.add_cities} onChange={(e) => setData('add_cities', e.target.checked)} />{t.addCities}</label>
            </Card>

            <div className="flex flex-wrap items-center gap-4">
                <Submit busy={processing}>{t.checkFile}</Submit>
                <span className="muted">{t.nothingSavedYet}</span>
            </div>
        </form>
    );
}
