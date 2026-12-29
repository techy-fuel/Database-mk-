import { Link, useForm } from '@inertiajs/react';
import { Card, Field, Select, Submit, TextArea } from '@/components/ui';
import {
    AssociationFields, EmploymentFields, GraduationFields, PlacementFields, StudentFields, emptyAssociation, emptyEmployment, emptyGraduation, emptyPlacement, emptyStudent, text, useOptionList,
    type Options, type Values,
} from '@/components/records';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Unit } from '@/lib/app';

export type CustomField = Unit & { data_type: 'text' | 'number' | 'date' | 'boolean'; is_required: boolean };
type Contact = { type: string; value: string; belongs_to: string };
type Guardian = { guardian_name: string; relation: string };
type Person = Record<string, string | number | null> & { id: number };
type Props = {
    person: (Person & { contacts: Contact[]; guardians: Guardian[]; custom: Values }) | null;
    cities: Unit[];
    fields: CustomField[];
    options: Options | null;
};
type FormData = { personal: Values; contacts: Contact[]; guardians: Guardian[]; custom: Values; record: string; first: Values; different_person: boolean };

const columns = ['full_name', 'full_name_latin', 'father_name', 'gender', 'date_of_birth', 'city_id', 'area', 'address', 'notes'];
const blank: Record<string, (o: Options) => Values> = {
    '': () => ({}),
    student: (o) => ({ ...emptyStudent, ...emptyPlacement(o) }),
    employment: () => ({ ...emptyEmployment, department_id: '', branch_id: '' }),
    graduation: () => ({ ...emptyGraduation }),
    association: () => ({ ...emptyAssociation, department_id: '', branch_id: '' }),
};

export default function Form({ person, cities, fields, options }: Props) {
    const { t, unitName } = useApp();
    const list = useOptionList();
    const form = useForm<FormData>({
        personal: Object.fromEntries(columns.map((c) => [c, text(person?.[c])])),
        contacts: person?.contacts ?? [],
        guardians: person?.guardians ?? [],
        custom: Object.fromEntries(fields.map((f) => [f.id, text(person?.custom[f.id])])),
        record: '',
        first: {},
        different_person: false,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string>;
    const setPersonal = (change: Values) => form.setData('personal', { ...data.personal, ...change });
    const setFirst = (change: Values) => form.setData('first', { ...data.first, ...change });
    const input = (key: string, label: string) => ({ label, value: data.personal[key], error: errors[key], onChange: (e: { target: { value: string } }) => setPersonal({ [key]: e.target.value }) });
    const setItem = <K extends 'contacts' | 'guardians'>(key: K, index: number, change: Partial<FormData[K][number]>) =>
        form.setData(key, data[key].map((x, i) => (i === index ? { ...x, ...change } : x)) as never);
    const removeItem = (key: 'contacts' | 'guardians', index: number) => form.setData(key, (data[key] as unknown[]).filter((_, i) => i !== index) as never);

    const save = () => {
        form.transform((d) => ({ ...d.personal, contacts: d.contacts, guardians: d.guardians, custom: d.custom, ...(person ? {} : { record: d.record, ...d.first, different_person: d.different_person }) }) as never);
        if (person) form.put(`/people/${person.id}`);
        else form.post('/people');
    };

    return (
        <AppLayout title={person ? t.editPerson : t.newPerson} actions={<Link href={person ? `/people/${person.id}` : '/people'} className="btn btn-outline">{t.back}</Link>}>
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); save(); }}>
                <Card title={t.personal}>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field {...input('full_name', t.name)} dir="auto" required />
                        <Field {...input('full_name_latin', t.latinName)} dir="ltr" />
                        <Field {...input('father_name', t.fatherName)} dir="auto" />
                        <Select {...input('gender', t.gender)}><option value="">{t.notSet}</option>{Object.entries(t.genders).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                        <Field {...input('date_of_birth', t.dateOfBirth)} type="date" />
                        <Select {...input('city_id', t.city)}><option value="">{t.notSet}</option>{list(cities, data.personal.city_id)}</Select>
                        <Field {...input('area', t.area)} dir="auto" />
                        <Field {...input('address', t.address)} dir="auto" />
                        <div className="md:col-span-2"><TextArea {...input('notes', t.notes)} dir="auto" help={t.notesHelp} /></div>
                    </div>
                </Card>

                <Card title={t.contacts}>
                    <p className="muted">{t.contactsHelp}</p>
                    <div className="mt-3 space-y-4">
                        {data.contacts.map((c, i) => (
                            <div key={i} className="grid items-start gap-3 md:grid-cols-[1fr_2fr_1fr_auto]">
                                <Select label={t.contactType} value={c.type} onChange={(e) => setItem('contacts', i, { type: e.target.value })}>{Object.entries(t.contactTypes).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                                <Field label={t.contactValue} dir="ltr" required value={c.value} error={errors[`contacts.${i}.value`]} onChange={(e) => setItem('contacts', i, { value: e.target.value })} />
                                <Select label={t.belongsTo} value={c.belongs_to} onChange={(e) => setItem('contacts', i, { belongs_to: e.target.value })}>{Object.entries(t.owners).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                                <button type="button" className="btn btn-outline md:mt-7" onClick={() => removeItem('contacts', i)}>{t.remove}</button>
                            </div>
                        ))}
                    </div>
                    <button type="button" className="btn btn-outline mt-3" onClick={() => form.setData('contacts', [...data.contacts, { type: 'mobile', value: '', belongs_to: 'self' }])}>{t.addContact}</button>
                </Card>

                <Card title={t.guardians}>
                    <div className="space-y-4">
                        {data.guardians.map((g, i) => (
                            <div key={i} className="grid items-start gap-3 md:grid-cols-[2fr_1fr_auto]">
                                <Field label={t.guardianName} dir="auto" required value={g.guardian_name} error={errors[`guardians.${i}.guardian_name`]} onChange={(e) => setItem('guardians', i, { guardian_name: e.target.value })} />
                                <Field label={t.relation} dir="auto" required value={g.relation} error={errors[`guardians.${i}.relation`]} onChange={(e) => setItem('guardians', i, { relation: e.target.value })} />
                                <button type="button" className="btn btn-outline md:mt-7" onClick={() => removeItem('guardians', i)}>{t.remove}</button>
                            </div>
                        ))}
                    </div>
                    <button type="button" className="btn btn-outline mt-3" onClick={() => form.setData('guardians', [...data.guardians, { guardian_name: '', relation: '' }])}>{t.addGuardian}</button>
                </Card>

                {fields.length > 0 && (
                    <Card title={t.otherFields}>
                        <div className="grid gap-4 md:grid-cols-2">
                            {fields.map((f) => {
                                const props = { label: unitName(f), required: f.is_required, value: data.custom[f.id], error: errors[`custom.${f.id}`], onChange: (e: { target: { value: string } }) => form.setData('custom', { ...data.custom, [f.id]: e.target.value }) };

                                return f.data_type === 'boolean'
                                    ? <Select key={f.id} {...props}><option value="">{t.notSet}</option><option value="1">{t.yes}</option><option value="0">{t.no}</option></Select>
                                    : <Field key={f.id} {...props} dir="auto" type={f.data_type} step={f.data_type === 'number' ? 'any' : undefined} />;
                            })}
                        </div>
                    </Card>
                )}

                {options && (
                    <Card title={t.firstRecord}>
                        <p className="muted mb-3">{t.firstRecordHelp}</p>
                        <div className="grid gap-4 md:grid-cols-2">
                            <div className="md:col-span-2">
                                <Select label={t.category} required value={data.record} error={errors.record} onChange={(e) => form.setData({ ...data, record: e.target.value, first: blank[e.target.value](options) })}>
                                    <option value="">{t.choose}</option>
                                    <option value="student">{t.categories.student}</option>
                                    <option value="employment">{t.categories.teacher} / {t.categories.staff}</option>
                                    <option value="graduation">{t.categories.graduate}</option>
                                    <option value="association">{t.categories.associated}</option>
                                </Select>
                            </div>
                            {data.record === 'student' && (
                                <>
                                    <StudentFields data={data.first} set={setFirst} errors={errors} />
                                    <PlacementFields data={data.first} set={setFirst} errors={errors} options={options} />
                                    <Field label={t.startsOn} type="date" required value={data.first.starts_on} error={errors.starts_on} onChange={(e) => setFirst({ starts_on: e.target.value })} />
                                </>
                            )}
                            {data.record === 'employment' && <EmploymentFields data={data.first} set={setFirst} errors={errors} options={options} />}
                            {data.record === 'graduation' && <GraduationFields data={data.first} set={setFirst} errors={errors} options={options} />}
                            {data.record === 'association' && <AssociationFields data={data.first} set={setFirst} errors={errors} options={options} />}
                        </div>
                    </Card>
                )}
                {(errors.duplicate || data.different_person) && (
                    <label className="card flex items-center gap-2 p-4"><input type="checkbox" checked={data.different_person} onChange={(e) => form.setData('different_person', e.target.checked)} />{t.differentPerson}</label>
                )}
                {form.hasErrors && <p role="alert" className="notice notice-error">! {Object.values(errors)[0]}</p>}
                <Submit busy={form.processing}>{t.save}</Submit>
            </form>
        </AppLayout>
    );
}
