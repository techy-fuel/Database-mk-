import { Link } from '@inertiajs/react';
import { Empty, Ltr, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Unit } from '@/lib/app';

export default function Index({ departments, branches }: { departments: Unit[]; branches: Unit[] }) {
    const { t, can } = useApp();

    const table = (title: string, units: Unit[], link: boolean) => (
        <section className="card overflow-hidden">
            <h2 className="p-4">{title} <span className="muted">({units.filter((u) => !u.is_main).length})</span></h2>
            {units.length === 0 ? <Empty>{t.noUnits}</Empty> : (
                <div className="relative overflow-x-auto">
                    <table className="table">
                        <thead><tr><th>{t.name}</th><th>{t.codeLabel}</th><th>{t.status}</th></tr></thead>
                        <tbody>
                            {units.map((u) => (
                                <tr key={u.id}>
                                    <td>{link ? <Link className="link" href={`/organisation/departments/${u.id}`}><UnitName unit={u} /></Link> : <UnitName unit={u} />} {u.is_main && <span className="badge">{t.mainCampus}</span>}</td>
                                    <td className="muted"><Ltr>{u.code}</Ltr></td>
                                    <td><span className={`badge ${u.is_active ? '' : 'badge-off'}`}>{u.is_active ? t.active : t.inactive}</span></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );

    return (
        <AppLayout title={t.organisation} actions={can('organisation.manage') && <Link href="/setup/departments" className="btn btn-outline">{t.setup}</Link>}>
            {departments.length + branches.length === 0 && <p className="notice notice-warning">! {t.noScope}</p>}
            {table(t.departments, departments, true)}
            {table(t.branches, branches, false)}
        </AppLayout>
    );
}
