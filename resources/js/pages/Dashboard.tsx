import { Link } from '@inertiajs/react';
import { Card, Ltr } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';

type Props = {
    counts: { students?: number; teachers?: number; staff?: number; departments?: number; branches?: number; users?: number };
    signIns: { id: number; event: string; ip: string | null; occurred_at: string }[];
};

export default function Dashboard({ counts, signIns }: Props) {
    const { t, date } = useApp();
    const tiles: [string, number | undefined, string][] = [
        [t.currentStudents, counts.students, '/people?category=student&status=active'],
        [t.currentTeachers, counts.teachers, '/people?category=teacher&status=active'],
        [t.currentStaff, counts.staff, '/people?category=staff&status=active'],
        [t.departments, counts.departments, '/organisation'],
        [t.branches, counts.branches, '/organisation'],
        [t.activeUsers, counts.users, '/users?status=active'],
    ];
    const unassigned = counts.departments === 0 && counts.branches === 0;

    return (
        <AppLayout title={t.dashboard}>
            {unassigned && <p className="notice notice-warning">! {t.noScope}</p>}
            <div className="grid gap-4 sm:grid-cols-3">
                {tiles.map(([label, value, href]) => value !== undefined && (
                    <Link key={label} href={href} className="card block p-5 hover:border-[var(--color-primary)]">
                        <span className="block text-[34px] leading-tight font-semibold text-[var(--color-primary-strong)]">{value}</span>
                        <span className="muted">{label}</span>
                    </Link>
                ))}
            </div>
            <Card title={t.recentSignIns}>
                <ul className="divide-y divide-[var(--color-border)]">
                    {signIns.map((s) => (
                        <li key={s.id} className="flex flex-wrap justify-between gap-x-6 py-2">
                            <span>{t.events[s.event]}</span>
                            <span className="muted">{date(s.occurred_at)} · <Ltr>{s.ip}</Ltr></span>
                        </li>
                    ))}
                </ul>
            </Card>
        </AppLayout>
    );
}
