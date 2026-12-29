import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Field, Ltr, Pagination, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';

type Row = { id: number; name: string; email: string; is_active: boolean; last_login_at: string | null; two_factor: boolean; roles: string[]; manageable: boolean };
type Filters = { search?: string; status?: string; role?: string; sort?: string; direction?: 'asc' | 'desc' };

export default function Index({ users, filters, roles }: { users: Paginated<Row>; filters: Filters; roles: string[] }) {
    const { t, can, date } = useApp();
    const [form, setForm] = useState({ search: filters.search ?? '', status: filters.status ?? '', role: filters.role ?? '' });

    const visit = (query: Record<string, string | undefined>) =>
        router.get('/users', Object.fromEntries(Object.entries(query).filter(([, v]) => v)) as Record<string, string>, { preserveState: true });

    const sort = filters.sort ?? 'name';
    const direction = filters.direction ?? 'asc';
    const header = (column: string, label: string) => (
        <th aria-sort={sort === column ? (direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
            <button type="button" className="hover:underline" onClick={() => visit({ ...filters, sort: column, direction: sort === column && direction === 'asc' ? 'desc' : 'asc' })}>
                {label} {sort === column && <span aria-hidden>{direction === 'asc' ? '↑' : '↓'}</span>}
            </button>
        </th>
    );

    return (
        <AppLayout title={t.users} actions={can('users.manage') && <Link href="/users/create" className="btn">{t.newUser}</Link>}>
            <form role="search" className="card grid items-end gap-4 p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto]" onSubmit={(e) => { e.preventDefault(); visit({ ...filters, ...form }); }}>
                <Field label={t.search} type="search" placeholder={t.searchUsers} value={form.search} onChange={(e) => setForm({ ...form, search: e.target.value })} />
                <Select label={t.status} value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value })}>
                    <option value="">{t.allStatuses}</option><option value="active">{t.active}</option><option value="inactive">{t.inactive}</option>
                </Select>
                <Select label={t.role} value={form.role} onChange={(e) => setForm({ ...form, role: e.target.value })}>
                    <option value="">{t.allRoles}</option>
                    {roles.map((r) => <option key={r} value={r}>{t.roleNames[r] ?? r}</option>)}
                </Select>
                <div className="flex gap-2">
                    <button className="btn">{t.apply}</button>
                    <button type="button" className="btn btn-outline" onClick={() => { setForm({ search: '', status: '', role: '' }); visit({}); }}>{t.clear}</button>
                </div>
            </form>
            <section className="card overflow-hidden">
                {users.data.length === 0 ? <Empty>{t.noUsers}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr>{header('name', t.name)}{header('email', t.email)}<th>{t.role}</th><th>{t.status}</th>{header('last_login_at', t.lastSignIn)}<th><span className="sr-only">{t.edit}</span></th></tr></thead>
                            <tbody>
                                {users.data.map((u) => (
                                    <tr key={u.id}>
                                        <td><bdi>{u.name}</bdi></td>
                                        <td><Ltr>{u.email}</Ltr></td>
                                        <td>{u.roles.map((r) => t.roleNames[r] ?? r).join('، ')}</td>
                                        <td className="space-x-2 whitespace-nowrap">
                                            <span className={`badge ${u.is_active ? '' : 'badge-off'}`}>{u.is_active ? t.active : t.inactive}</span>
                                            <span className={`badge ${u.two_factor ? '' : 'badge-off'}`}>{u.two_factor ? t.twoStepOn : t.twoStepOff}</span>
                                        </td>
                                        <td className="whitespace-nowrap">{date(u.last_login_at)}</td>
                                        <td>{u.manageable && <Link className="link" href={`/users/${u.id}/edit`} aria-label={`${t.edit}: ${u.name}`}>{t.edit}</Link>}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={users} />
            </section>
        </AppLayout>
    );
}
