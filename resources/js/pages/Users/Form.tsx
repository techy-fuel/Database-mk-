import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Card, ConfirmDialog, Field, Select, Submit } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Unit } from '@/lib/app';

type Scope = { department_id: number | null; branch_id: number | null };
type Props = {
    user: { id: number; name: string; email: string; is_active: boolean; two_factor: boolean; roles: string[]; scopes: Scope[] } | null;
    roles: { name: string; unrestricted: boolean }[];
    departments: Unit[];
    branches: Unit[];
};

export default function Form({ user, roles, departments, branches }: Props) {
    const { t, unitName } = useApp();
    const [asking, setAsking] = useState<'deactivate' | 'twoFactor' | null>(null);
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        is_active: user?.is_active ?? true,
        roles: user?.roles ?? [],
        scopes: user?.scopes ?? [],
    });
    const errors = form.errors as Record<string, string>;
    const errorFor = (prefix: string) => Object.entries(errors).find(([key]) => key === prefix || key.startsWith(`${prefix}.`))?.[1];
    const unrestricted = roles.some((r) => r.unrestricted && form.data.roles.includes(r.name));

    const save = () => (user ? form.put(`/users/${user.id}`, { onFinish: () => setAsking(null) }) : form.post('/users'));
    const setScope = (index: number, change: Partial<Scope>) => form.setData('scopes', form.data.scopes.map((s, i) => (i === index ? { ...s, ...change } : s)));
    const number = (value: string) => (value ? Number(value) : null);

    return (
        <AppLayout title={user ? t.editUser : t.newUser} actions={<Link href="/users" className="btn btn-outline">{t.back}</Link>}>
            <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); if (user?.is_active && !form.data.is_active) setAsking('deactivate'); else save(); }}>
                <Card>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Field label={t.name} required value={form.data.name} error={errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <Field label={t.email} type="email" dir="ltr" required value={form.data.email} error={errors.email} onChange={(e) => form.setData('email', e.target.value.toLowerCase())} />
                        <Field label={user ? t.resetPassword : t.temporaryPassword} help={user ? t.resetHelp : t.temporaryHelp} type="text" dir="ltr" autoComplete="off" required={!user} value={form.data.password} error={errors.password} onChange={(e) => form.setData('password', e.target.value)} />
                        <div>
                            <label className="flex items-center gap-2 md:mt-8">
                                <input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />{t.accountActive}
                            </label>
                            <p className="muted mt-1">{t.inactiveHelp}</p>
                        </div>
                    </div>
                </Card>

                <Card>
                    <fieldset>
                        <legend className="mb-2 font-semibold">{t.role}</legend>
                        {roles.map((r) => (
                            <label key={r.name} className="flex items-center gap-2 py-1">
                                <input type="checkbox" checked={form.data.roles.includes(r.name)} onChange={(e) => form.setData('roles', e.target.checked ? [...form.data.roles, r.name] : form.data.roles.filter((x) => x !== r.name))} />
                                {t.roleNames[r.name] ?? r.name}
                            </label>
                        ))}
                        {errorFor('roles') && <p role="alert" className="text-[var(--color-error)]">{errorFor('roles')}</p>}
                    </fieldset>
                </Card>

                <Card title={t.access}>
                    <p className={unrestricted ? 'notice' : 'muted'}>{unrestricted ? t.accessUnrestricted : t.accessHelp}</p>
                    {!unrestricted && form.data.scopes.length === 0 && <p className="notice notice-warning mt-3">! {t.accessNone}</p>}
                    <div className="mt-3 space-y-3">
                        {form.data.scopes.map((scope, i) => (
                            <div key={i} className="grid items-end gap-3 md:grid-cols-[1fr_1fr_auto]">
                                <Select label={t.departments} value={scope.department_id ?? ''} onChange={(e) => setScope(i, { department_id: number(e.target.value) })}>
                                    <option value="">{t.anyDepartment}</option>
                                    {departments.map((d) => <option key={d.id} value={d.id}>{unitName(d)}</option>)}
                                </Select>
                                <Select label={t.branches} value={scope.branch_id ?? ''} onChange={(e) => setScope(i, { branch_id: number(e.target.value) })}>
                                    <option value="">{t.anyBranch}</option>
                                    {branches.map((b) => <option key={b.id} value={b.id}>{unitName(b)}</option>)}
                                </Select>
                                <button type="button" className="btn btn-outline" onClick={() => form.setData('scopes', form.data.scopes.filter((_, x) => x !== i))}>{t.remove}</button>
                            </div>
                        ))}
                    </div>
                    {errorFor('scopes') && <p role="alert" className="mt-2 text-[var(--color-error)]">{errorFor('scopes')}</p>}
                    <button type="button" className="btn btn-outline mt-3" onClick={() => form.setData('scopes', [...form.data.scopes, { department_id: null, branch_id: null }])}>{t.addAccess}</button>
                </Card>

                <div className="flex flex-wrap gap-3">
                    <Submit busy={form.processing}>{t.save}</Submit>
                    {user?.two_factor && <button type="button" className="btn btn-outline" onClick={() => setAsking('twoFactor')}>{t.resetTwoFactor}</button>}
                </div>
            </form>

            <ConfirmDialog open={asking === 'deactivate'} danger title={t.deactivateTitle} text={t.deactivateText} busy={form.processing} onConfirm={save} onClose={() => setAsking(null)} />
            <ConfirmDialog open={asking === 'twoFactor'} danger title={t.resetTwoFactor} text={t.resetTwoFactorText} onConfirm={() => router.delete(`/users/${user!.id}/two-factor`, { onFinish: () => setAsking(null) })} onClose={() => setAsking(null)} />
        </AppLayout>
    );
}
