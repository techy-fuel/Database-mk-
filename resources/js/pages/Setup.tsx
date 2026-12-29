import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Field, Ltr, Modal, Select, Submit, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Unit } from '@/lib/app';

type Value = string | number | boolean | number[] | null;
type Row = Record<string, Value> & { id: number };
type Props = { type: string; types: string[]; rows: Row[]; departments: Unit[]; branches: Unit[]; courses: Unit[] };

export default function Setup({ type, types, rows, departments, branches, courses }: Props) {
    const { t } = useApp();
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const blocked = type === 'classes' && courses.length === 0;

    return (
        <AppLayout title={t.setup} actions={!blocked && <button type="button" className="btn" onClick={() => setEditing('new')}>{t.add}: {t.setupTypes[type]}</button>}>
            <nav aria-label={t.setup} className="flex flex-wrap gap-2">
                {types.map((x) => <Link key={x} href={`/setup/${x}`} className={`btn ${x === type ? '' : 'btn-outline'}`} aria-current={x === type ? 'page' : undefined}>{t.setupTypes[x]}</Link>)}
            </nav>
            <p className="muted">{t.setupHelp}</p>
            {blocked && <p className="notice notice-warning">! {t.needParent}</p>}
            <section className="card overflow-hidden">
                {rows.length === 0 ? <Empty>{t.noSetup}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.name}</th><th>{t.codeLabel} / {t.runsAt}</th><th>{t.status}</th><th><span className="sr-only">{t.edit}</span></th></tr></thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.id}>
                                        <td><Names row={r} /> {r.is_main && <span className="badge">{t.mainCampus}</span>}</td>
                                        <td className="muted"><Details type={type} row={r} departments={departments} branches={branches} courses={courses} /></td>
                                        <td className="whitespace-nowrap">
                                            {'is_active' in r && <span className={`badge ${r.is_active ? '' : 'badge-off'}`}>{r.is_active ? t.active : t.inactive}</span>}
                                            {type === 'sessions' && r.is_current && <span className="badge">{t.isCurrent}</span>}
                                        </td>
                                        <td><button type="button" className="link" aria-label={`${t.edit}: ${r.name_en ?? r.name_ur ?? r.name}`} onClick={() => setEditing(r)}>{t.edit}</button></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
            {editing && <Editor key={editing === 'new' ? 'new' : editing.id} type={type} row={editing === 'new' ? null : editing} departments={departments} branches={branches} courses={courses} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function Names({ row }: { row: Row }) {
    return 'name' in row ? <bdi>{String(row.name)}</bdi> : (
        <>{row.name_ur && <UnitName unit={{ id: row.id, name_ur: String(row.name_ur), name_en: null }} />}{row.name_ur && row.name_en && <br />}{row.name_en && <Ltr>{String(row.name_en)}</Ltr>}</>
    );
}

function Details({ type, row, departments, branches, courses }: Omit<Props, 'types' | 'rows'> & { row: Row }) {
    const { t, day } = useApp();
    const name = (list: Unit[], id: Value) => {
        const unit = list.find((u) => u.id === id);

        return unit && <UnitName unit={unit} />;
    };
    const linked = (row.branch_ids as number[] | undefined) ?? [];

    switch (type) {
        case 'departments': return <><Ltr>{String(row.code)}</Ltr><br />{t.runsAt}: {linked.length === 0 ? t.none : linked.map((id, i) => <span key={id}>{i > 0 && '، '}{name(branches, id)}</span>)}</>;
        case 'branches': return <><Ltr>{String(row.code)}</Ltr>{row.city && <><br /><bdi>{String(row.city)}</bdi></>}</>;
        case 'courses': return <>{name(departments, row.department_id)}</>;
        case 'classes': return <>{name(courses, row.course_id)} · {name(branches, row.branch_id)}</>;
        case 'sessions': return <>{row.hijri_label && <><bdi>{String(row.hijri_label)}</bdi> · </>}{day(String(row.starts_on))} – {day(String(row.ends_on))}</>;
        case 'fields': return <>{t.dataTypes[String(row.data_type)]}{row.is_required && ` · ${t.isRequired}`}</>;
        default: return null;
    }
}

const blanks: Record<string, Record<string, Value>> = {
    departments: { name_ur: '', name_en: '', code: '', branch_ids: [], is_active: true },
    branches: { name_ur: '', name_en: '', code: '', city: '', address: '', is_active: true },
    courses: { name_ur: '', name_en: '', department_id: '', is_active: true },
    classes: { name_ur: '', name_en: '', course_id: '', branch_id: '', is_active: true },
    sessions: { name: '', hijri_label: '', starts_on: '', ends_on: '', is_current: false },
    cities: { name_ur: '', name_en: '', is_active: true },
    fields: { name_ur: '', name_en: '', data_type: 'text', is_required: false, is_active: true },
};

function Editor({ type, row, departments, branches, courses, onClose }: Omit<Props, 'types' | 'rows'> & { row: Row | null; onClose: () => void }) {
    const { t, unitName } = useApp();
    const blank = blanks[type];
    const form = useForm<Record<string, Value>>(row ? Object.fromEntries(Object.keys(blank).map((k) => [k, row[k] ?? blank[k]])) : blank);
    const errors = form.errors as Record<string, string>;
    const labels: Record<string, string> = {
        name: t.name, name_ur: t.nameUr, name_en: t.nameEn, code: t.codeLabel, city: t.city, address: t.address, hijri_label: t.hijriLabel,
        starts_on: t.from, ends_on: t.until, is_active: t.isActive, is_current: t.isCurrent, is_required: t.isRequired,
        department_id: t.department, course_id: t.course, branch_id: t.branch, data_type: t.dataType,
    };
    const parents: Record<string, Unit[]> = { department_id: departments, course_id: courses, branch_id: branches };
    const linked = form.data.branch_ids as number[];

    const input = (key: string) => {
        const value = form.data[key];
        const common = { label: labels[key], error: errors[key] };
        if (typeof value === 'boolean') return <label key={key} className="flex items-center gap-2"><input type="checkbox" checked={value} onChange={(e) => form.setData(key, e.target.checked)} />{labels[key]}</label>;
        if (key === 'branch_ids') {
            return (
                <fieldset key={key} className="md:col-span-2">
                    <legend className="mb-1">{t.runsAt}</legend>
                    {branches.map((b) => <label key={b.id} className="flex items-center gap-2 py-1"><input type="checkbox" checked={linked.includes(b.id)} onChange={(e) => form.setData(key, e.target.checked ? [...linked, b.id] : linked.filter((x) => x !== b.id))} />{unitName(b)}</label>)}
                </fieldset>
            );
        }
        if (parents[key]) return <Select key={key} {...common} required disabled={!!row} help={row ? t.fixedHelp : undefined} value={String(value)} onChange={(e) => form.setData(key, Number(e.target.value) || '')}><option value="">{t.choose}</option>{parents[key].map((u) => <option key={u.id} value={u.id}>{unitName(u)}</option>)}</Select>;
        if (key === 'data_type') return <Select key={key} {...common} value={String(value)} onChange={(e) => form.setData(key, e.target.value)}>{Object.entries(t.dataTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>;

        return <Field key={key} {...common} type={key.endsWith('_on') ? 'date' : 'text'} dir={['code', 'name_en'].includes(key) ? 'ltr' : 'auto'} help={key === 'code' ? t.codeHelp : undefined}
            required={['name', 'code', 'starts_on', 'ends_on'].includes(key) || (key === 'name_ur' && ['departments', 'branches'].includes(type))} value={String(value)} onChange={(e) => form.setData(key, e.target.value)} />;
    };

    return (
        <Modal title={`${row ? t.edit : t.add}: ${t.setupTypes[type]}`} onClose={onClose}>
            <form onSubmit={(e) => { e.preventDefault(); form.submit(row ? 'put' : 'post', `/setup/${type}${row ? `/${row.id}` : ''}`, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 md:grid-cols-2">{Object.keys(blank).map(input)}</div>
                <div className="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={form.processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
