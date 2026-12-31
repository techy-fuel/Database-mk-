import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Field, Modal, Select, Submit, TextArea } from '@/components/ui';
import { useApp, type Unit } from '@/lib/app';

export type Session = { id: number; name: string; hijri_label: string | null; is_current: boolean };
export type Options = {
    departments: Unit[];
    branches: Unit[];
    pairs: { department_id: number; branch_id: number }[];
    courses: (Unit & { department_id: number })[];
    classes: (Unit & { course_id: number; branch_id: number })[];
    sessions: Session[];
};
export type Values = Record<string, string>;
type Props = { data: Values; set: (change: Values) => void; errors: Record<string, string>; options: Options; optional?: boolean };

export const sessionName = (s: Session) => (s.hijri_label ? `${s.name} (${s.hijri_label})` : s.name);
export const today = () => new Date().toLocaleDateString('en-CA');
export const text = (value: unknown) => (value === null || value === undefined ? '' : String(value));

export function useOptionList() {
    const { unitName } = useApp();

    // An entry that is switched off stays visible only where it is already chosen.
    return (units: Unit[], selected?: string) =>
        units.filter((u) => u.is_active !== false || String(u.id) === selected).map((u) => <option key={u.id} value={u.id}>{unitName(u)}</option>);
}

/** Department first; each choice narrows the next, so an impossible combination cannot be picked. */
export function PlacementFields({ data, set, errors, options, optional }: Props) {
    const { t } = useApp();
    const list = useOptionList();
    const offered = options.pairs.filter((p) => String(p.department_id) === data.department_id).map((p) => p.branch_id);
    // In an import the department may come from the file, so the branch can be chosen without it.
    const branches = optional && !data.department_id ? options.branches : options.branches.filter((b) => offered.includes(b.id));

    const setDepartment = (department_id: string) => {
        const places = options.pairs.filter((p) => String(p.department_id) === department_id);
        set({ department_id, branch_id: places.length === 1 ? String(places[0].branch_id) : '', course_id: '', class_id: '' });
    };

    return (
        <>
            <Select label={t.department} required={!optional} value={data.department_id} error={errors.department_id} onChange={(e) => setDepartment(e.target.value)}>
                <option value="">{t.choose}</option>
                {list(options.departments.filter((d) => options.pairs.some((p) => p.department_id === d.id)), data.department_id)}
            </Select>
            <Select label={t.branch} required={!optional} value={data.branch_id} error={errors.branch_id} onChange={(e) => set({ branch_id: e.target.value, class_id: '' })}>
                <option value="">{t.choose}</option>{list(branches, data.branch_id)}
            </Select>
            <Select label={t.course} value={data.course_id} error={errors.course_id} onChange={(e) => set({ course_id: e.target.value, class_id: '' })}>
                <option value="">{t.none}</option>{list(options.courses.filter((c) => String(c.department_id) === data.department_id), data.course_id)}
            </Select>
            <Select label={t.class} value={data.class_id} error={errors.class_id} onChange={(e) => set({ class_id: e.target.value })}>
                <option value="">{t.none}</option>{list(options.classes.filter((c) => String(c.course_id) === data.course_id && String(c.branch_id) === data.branch_id), data.class_id)}
            </Select>
            <Select label={t.session} value={data.academic_session_id} error={errors.academic_session_id} onChange={(e) => set({ academic_session_id: e.target.value })}>
                <option value="">{t.none}</option>{options.sessions.map((s) => <option key={s.id} value={s.id}>{sessionName(s)}</option>)}
            </Select>
        </>
    );
}

export const emptyPlacement = (options: Options): Values => ({
    department_id: '', branch_id: '', course_id: '', class_id: '',
    academic_session_id: text(options.sessions.find((s) => s.is_current)?.id), starts_on: today(),
});
export const emptyStudent: Values = { registration_no: '', admitted_on: '', admission_year: '' };
export const emptyEmployment: Values = { kind: 'teacher', designation: '', joined_on: '', ended_on: '', previous_service: '', confidential_notes: '' };
export const emptyGraduation: Values = { department_id: '', branch_id: '', course_id: '', graduation_year: '', hijri_year: '', certificate_no: '' };
export const emptyAssociation: Values = { association_type: '', starts_on: '', ended_on: '' };

export function StudentFields({ data, set, errors }: Omit<Props, 'options'>) {
    const { t } = useApp();

    return (
        <>
            <Field label={t.registrationNo} dir="auto" value={data.registration_no} error={errors.registration_no} onChange={(e) => set({ registration_no: e.target.value })} />
            <Field label={t.admittedOn} type="date" value={data.admitted_on} error={errors.admitted_on} onChange={(e) => set({ admitted_on: e.target.value })} />
            <Field label={t.admissionYear} type="number" min={1900} max={2200} value={data.admission_year} error={errors.admission_year} onChange={(e) => set({ admission_year: e.target.value })} />
        </>
    );
}

function PlaceFields({ data, set, errors, options }: Props) {
    const { t } = useApp();
    const list = useOptionList();

    return (
        <>
            <Select label={t.department} value={data.department_id} error={errors.department_id} onChange={(e) => set({ department_id: e.target.value })}>
                <option value="">{t.none}</option>{list(options.departments, data.department_id)}
            </Select>
            <Select label={t.branch} value={data.branch_id} error={errors.branch_id} onChange={(e) => set({ branch_id: e.target.value })}>
                <option value="">{t.none}</option>{list(options.branches, data.branch_id)}
            </Select>
        </>
    );
}

export function EmploymentFields(props: Props) {
    const { data, set, errors } = props;
    const { t, can } = useApp();

    return (
        <>
            <Select label={t.kind} value={data.kind} error={errors.kind} onChange={(e) => set({ kind: e.target.value })}>
                {['teacher', 'staff'].map((k) => <option key={k} value={k}>{t.categories[k]}</option>)}
            </Select>
            <Field label={t.designation} required value={data.designation} error={errors.designation} onChange={(e) => set({ designation: e.target.value })} />
            <PlaceFields {...props} />
            <Field label={t.joinedOn} type="date" value={data.joined_on} error={errors.joined_on} onChange={(e) => set({ joined_on: e.target.value })} />
            <Field label={t.endedOn} type="date" value={data.ended_on} error={errors.ended_on} onChange={(e) => set({ ended_on: e.target.value })} />
            {can('employment.private') && (
                <div className="space-y-4 md:col-span-2">
                    <p className="notice">{t.privateHelp}</p>
                    <TextArea label={t.previousService} value={data.previous_service} error={errors.previous_service} onChange={(e) => set({ previous_service: e.target.value })} />
                    <TextArea label={t.confidentialNotes} value={data.confidential_notes} error={errors.confidential_notes} onChange={(e) => set({ confidential_notes: e.target.value })} />
                </div>
            )}
        </>
    );
}

export function AssociationFields(props: Props) {
    const { data, set, errors } = props;
    const { t } = useApp();

    return (
        <>
            <Field label={t.associationType} required value={data.association_type} error={errors.association_type} onChange={(e) => set({ association_type: e.target.value })} />
            <PlaceFields {...props} />
            <Field label={t.startsOn} type="date" value={data.starts_on} error={errors.starts_on} onChange={(e) => set({ starts_on: e.target.value })} />
            <Field label={t.endedOn} type="date" value={data.ended_on} error={errors.ended_on} onChange={(e) => set({ ended_on: e.target.value })} />
        </>
    );
}

export function GraduationFields(props: Props & { linked?: boolean }) {
    const { data, set, errors, options, linked } = props;
    const { t } = useApp();
    const list = useOptionList();

    return (
        <>
            <p className="notice md:col-span-2">{linked ? t.linkedHelp : t.graduationHelp}</p>
            {!linked && (
                <>
                    <Select label={t.department} required value={data.department_id} error={errors.department_id} onChange={(e) => set({ department_id: e.target.value, course_id: '' })}>
                        <option value="">{t.choose}</option>{list(options.departments, data.department_id)}
                    </Select>
                    <Select label={t.branch} value={data.branch_id} error={errors.branch_id} onChange={(e) => set({ branch_id: e.target.value })}>
                        <option value="">{t.notSet}</option>{list(options.branches, data.branch_id)}
                    </Select>
                    <Select label={t.course} value={data.course_id} error={errors.course_id} onChange={(e) => set({ course_id: e.target.value })}>
                        <option value="">{t.none}</option>{list(options.courses.filter((c) => String(c.department_id) === data.department_id), data.course_id)}
                    </Select>
                    <Field label={t.graduationYear} type="number" min={1900} max={2200} value={data.graduation_year} error={errors.graduation_year} help={t.yearHelp} onChange={(e) => set({ graduation_year: e.target.value })} />
                </>
            )}
            <Field label={t.hijriYear} type="number" min={1300} max={1699} value={data.hijri_year} error={errors.hijri_year} onChange={(e) => set({ hijri_year: e.target.value })} />
            <Field label={t.certificateNo} dir="auto" maxLength={60} value={data.certificate_no} error={errors.certificate_no} onChange={(e) => set({ certificate_no: e.target.value })} />
        </>
    );
}

export function GraduationYear({ graduation }: { graduation: { graduation_year: number | null; hijri_year: number | null } }) {
    const { t } = useApp();

    return <>{[graduation.graduation_year, graduation.hijri_year && `${graduation.hijri_year} ${t.hijriShort}`].filter(Boolean).join(' · ')}</>;
}

export function CountryOptions({ codes }: { codes: string[] }) {
    const { country, locale } = useApp();

    return codes.map((c) => [c, country(c)]).sort((a, b) => a[1].localeCompare(b[1], locale)).map(([code, name]) => <option key={code} value={code}>{name}</option>);
}

export const pick = (blank: Values, from: object): Values => Object.fromEntries(Object.keys(blank).map((k) => [k, text((from as Record<string, unknown>)[k])]));

export type FieldsProps = { data: Values; set: (change: Values) => void; errors: Record<string, string> };

export function RecordDialog({ title, url, method = 'post', initial, onClose, children }: { title: string; url: string; method?: 'post' | 'put'; initial: Values; onClose: () => void; children: (props: FieldsProps) => ReactNode }) {
    const { t } = useApp();
    const form = useForm<Values>(initial);

    return (
        <Modal title={title} onClose={onClose}>
            <form onSubmit={(e) => { e.preventDefault(); form.submit(method, url, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="grid gap-4 md:grid-cols-2">{children({ data: form.data, set: (change) => form.setData({ ...form.data, ...change }), errors: form.errors as Record<string, string> })}</div>
                <div className="mt-5 flex flex-wrap justify-end gap-3">
                    <button type="button" className="btn btn-outline" onClick={onClose}>{t.cancel}</button>
                    <Submit busy={form.processing}>{t.save}</Submit>
                </div>
            </form>
        </Modal>
    );
}
