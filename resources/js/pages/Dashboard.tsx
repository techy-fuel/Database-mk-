import { Deferred, Link } from '@inertiajs/react';
import { BarList, FigureTable, YearColumns, type Table } from '@/components/figures';
import { Card, Ltr } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';

type Props = {
    counts: Record<string, number | undefined>;
    charts?: Record<'department' | 'branch' | 'city' | 'graduation', Table> | null;
    recent: { id: number; full_name: string; created_at: string }[] | null;
    imports: { id: number; original_name: string; status: string; records_count: number; saved_count: number; created_at: string }[] | null;
    campaigns: Table[] | null;
    health: string[];
    events: { id: number; title: string; location: string | null; starts_at: string }[] | null;
    signIns: { id: number; event: string; ip: string | null; occurred_at: string }[];
};

export default function Dashboard({ counts, charts, recent, imports, campaigns, signIns, events, health }: Props) {
    const { t, date, moment, can } = useApp();
    const tiles: [string, number | undefined, string][] = [
        [t.campaignsWaiting, counts.campaigns, '/messaging/campaigns'],
        [t.audiencesWaiting, counts.audiences, '/messaging/audiences'],
        [t.registeredPeople, counts.people, '/people'],
        [t.currentStudents, counts.students, '/people?category=student&status=active'],
        [t.formerStudents, counts.former, '/people?category=former'],
        [t.alumni, counts.alumni, '/alumni'],
        [t.currentTeachers, counts.teachers, '/people?category=teacher&status=active'],
        [t.currentStaff, counts.staff, '/people?category=staff&status=active'],
        [t.departments, counts.departments, '/organisation'],
        [t.branches, counts.branches, '/organisation'],
        [t.activeUsers, counts.users, '/users?status=active'],
    ];
    const years = charts?.graduation.years ?? [];
    const onlyHijri = (charts?.graduation.rows ?? []).reduce((sum, r) => sum + (r.cells[0].n ?? 0), 0) - years.reduce((sum, y) => sum + y.n, 0);
    const report = can('reports.view') ? '/reports/people' : undefined;
    const unassigned = counts.departments === 0 && counts.branches === 0;

    return (
        <AppLayout title={t.dashboard}>
            {health.map((problem) => <p key={problem} className="notice notice-warning">! {problem}</p>)}
            {unassigned && <p className="notice notice-warning">! {t.noScope}</p>}
            <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                {tiles.map(([label, value, href]) => value !== undefined && (
                    <Link key={label} href={href} className="card block p-5 hover:border-[var(--color-primary)]">
                        <span className="block text-[34px] leading-tight font-semibold text-[var(--color-primary-strong)]">{value}</span>
                        <span className="muted">{label}</span>
                    </Link>
                ))}
            </div>
            {charts !== null && (
                <Deferred data="charts" fallback={<p className="muted" role="status">{t.counting}</p>}>
                    <>{charts && (
                        <div className="grid items-start gap-5 lg:grid-cols-2">
                            <Card title={t.studentsByDepartment}><BarList table={charts.department} more={report} /></Card>
                            <Card title={t.studentsByBranch}><BarList table={charts.branch} more={report} /></Card>
                            <Card title={charts.graduation.title}>
                                <YearColumns years={years} />
                                {onlyHijri > 0 && <p className="muted mt-2">{t.onlyHijri}: <strong>{onlyHijri}</strong></p>}
                                {report && <p className="mt-3"><Link className="link" href={report}>{t.fullReport}</Link></p>}
                            </Card>
                            <Card title={t.peopleByCity}><BarList table={charts.city} more={report} /></Card>
                        </div>
                    )}</>
                </Deferred>
            )}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                {recent && (
                    <Card title={t.recentPeople}>
                        {recent.length === 0 && <p className="muted">{t.noFigures}</p>}
                        <ul className="divide-y divide-[var(--color-border)]">
                            {recent.map((p) => <li key={p.id} className="flex flex-wrap justify-between gap-x-6 py-2"><Link className="link" href={`/people/${p.id}`}><bdi>{p.full_name}</bdi></Link><span className="muted">{date(p.created_at)}</span></li>)}
                        </ul>
                    </Card>
                )}
                {imports && (
                    <Card title={t.recentImports}>
                        {imports.length === 0 && <p className="muted">{t.noFigures}</p>}
                        <ul className="divide-y divide-[var(--color-border)]">
                            {imports.map((b) => (
                                <li key={b.id} className="py-2">
                                    <span className="flex flex-wrap justify-between gap-x-6"><Link className="link min-w-0 break-words" href={`/imports/${b.id}`}><bdi>{b.original_name}</bdi></Link><span className="muted">{date(b.created_at)}</span></span>
                                    <span className="muted">{t.importStatuses[b.status]} · {t.savedOf.replace(':saved', String(b.saved_count)).replace(':all', String(b.records_count))}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </div>
            {campaigns && (campaigns.some((x) => x.rows.length > 0) ? (
                <>
                    {campaigns.slice(1).filter((x) => x.rows.length > 0).map((x) => <FigureTable key={x.key} table={{ ...x, title: x.key === 'campaign_live' ? t.latestCampaigns : `${t.latestCampaigns}: ${x.title}` }} />)}
                    <p><Link className="link" href="/reports/campaigns">{t.campaignReport}</Link></p>
                </>
            ) : <Card title={t.latestCampaigns}><p className="muted">{t.noCampaigns}</p></Card>)}
            {events && (
                <Card title={t.upcomingEvents}>
                    {events.length === 0 && <p className="muted">{t.noEvents}</p>}
                    <ul className="divide-y divide-[var(--color-border)]">
                        {events.map((e) => (
                            <li key={e.id} className="flex flex-wrap justify-between gap-x-6 py-2">
                                <Link className="link" href={`/events/${e.id}`}><bdi>{e.title}</bdi></Link>
                                <span className="muted">{moment(e.starts_at)}{e.location && <> · <bdi>{e.location}</bdi></>}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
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
