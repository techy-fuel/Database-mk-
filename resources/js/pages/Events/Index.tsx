import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Pagination, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';
import EventDialog, { type EventChoices, type EventData } from './EventDialog';

export default function Index({ events, past, ...choices }: EventChoices & { events: Paginated<EventData & { registered: number }>; past: boolean }) {
    const { t, can, moment } = useApp();
    const [adding, setAdding] = useState(false);

    return (
        <AppLayout title={t.events_} actions={can('events.manage') && <button type="button" className="btn" onClick={() => setAdding(true)}>{t.newEvent}</button>}>
            <nav className="flex gap-2" aria-label={t.events_}>
                <Link href="/events" className={`btn ${past ? 'btn-outline' : ''}`} aria-current={past ? undefined : 'page'}>{t.upcoming}</Link>
                <Link href="/events?when=past" className={`btn ${past ? '' : 'btn-outline'}`} aria-current={past ? 'page' : undefined}>{t.past}</Link>
            </nav>
            <section className="card overflow-hidden">
                {events.data.length === 0 ? <Empty>{t.noEvents}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.eventTitle}</th><th>{t.startsAt}</th><th>{t.organisedBy}</th><th>{t.audience}</th><th>{t.registered}</th></tr></thead>
                            <tbody>
                                {events.data.map((e) => (
                                    <tr key={e.id}>
                                        <td><Link className="link" href={`/events/${e.id}`}><bdi>{e.title}</bdi></Link>{e.status === 'cancelled' && <> <span className="badge badge-off">{t.eventStatuses.cancelled}</span></>}{e.location && <><br /><span className="muted"><bdi>{e.location}</bdi></span></>}</td>
                                        <td className="min-w-36">{moment(e.starts_at)}</td>
                                        <td>{e.department && <UnitName unit={e.department} />}{e.department && e.branch && ' · '}{e.branch && <UnitName unit={e.branch} />}{!e.department && !e.branch && t.wholeInstitution}</td>
                                        <td>{t.audiences[e.audience]}</td>
                                        <td>{e.registered}{e.capacity && ` / ${e.capacity}`}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination page={events} />
            </section>
            {adding && <EventDialog {...choices} onClose={() => setAdding(false)} />}
        </AppLayout>
    );
}
