import { useForm } from '@inertiajs/react';
import { Card, Field, Submit } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';

type Role = { id: number; name: string; users: number; locked: boolean; permissions: string[] };

function RoleCard({ role, permissions }: { role: Role; permissions: string[] }) {
    const { t } = useApp();
    const form = useForm({ permissions: role.permissions });

    return (
        <Card title={t.roleNames[role.name] ?? role.name}>
            <p className="muted mb-2">{t.users}: {role.users}</p>
            {role.locked && <p className="notice mb-3">{t.lockedRole}</p>}
            <form onSubmit={(e) => { e.preventDefault(); form.put(`/roles/${role.id}`, { preserveScroll: true, onSuccess: () => form.setDefaults() }); }}>
                {permissions.map((p) => (
                    <label key={p} className="flex items-center gap-2 py-1">
                        <input type="checkbox" disabled={role.locked} checked={form.data.permissions.includes(p)} onChange={(e) => form.setData('permissions', e.target.checked ? [...form.data.permissions, p] : form.data.permissions.filter((x) => x !== p))} />
                        {t.permissions[p] ?? p}
                    </label>
                ))}
                {!role.locked && form.isDirty && <div className="mt-3"><Submit busy={form.processing}>{t.save}</Submit></div>}
            </form>
        </Card>
    );
}

export default function Index({ roles, permissions }: { roles: Role[]; permissions: string[] }) {
    const { t } = useApp();
    const form = useForm({ name: '' });

    return (
        <AppLayout title={t.roles}>
            <div className="grid items-start gap-4 md:grid-cols-2">
                {roles.map((r) => <RoleCard key={r.id} role={r} permissions={permissions} />)}
                <Card title={t.newRole}>
                    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.post('/roles', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                        <Field label={t.name} required maxLength={60} value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <Submit busy={form.processing}>{t.addRole}</Submit>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
