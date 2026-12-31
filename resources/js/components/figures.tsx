import { Link } from '@inertiajs/react';
import { Card } from '@/components/ui';
import { useApp } from '@/lib/app';

type Cell = { n: number | null; href: string | null };
export type Row = { label: string; info?: string; on?: string; href?: string; cells: Cell[] };
export type Table = { key: string; title: string; columns: string[]; rows: Row[]; years?: { year: number; n: number; href: string }[] };

/** A length next to its number. The number is always written, so the bar is only decoration. */
function Bar({ share }: { share: number }) {
    return <span className="chart-track" aria-hidden="true">{share > 0 && <span className="chart-bar" style={{ width: `${share * 100}%` }} />}</span>;
}

const Figure = ({ cell: { n, href } }: { cell: Cell }) => (n === null ? <>—</> : href ? <Link className="link" href={href}>{n}</Link> : <>{n}</>);

/** The largest entries as bars. The rest is added up, never silently dropped. */
export function BarList({ table, limit = 8, more }: { table: Table; limit?: number; more?: string }) {
    const { t } = useApp();
    // Only entries that can be opened are compared; people without this detail are stated below.
    const missing = table.rows.reduce((sum, r) => sum + (r.cells[0].href ? 0 : r.cells[0].n ?? 0), 0);
    const rows = table.rows.filter((r) => r.cells[0].href).map((r) => ({ label: r.label, n: r.cells[0].n ?? 0, href: r.cells[0].href! })).sort((a, b) => b.n - a.n);
    if (rows.length === 0 && !missing) return <p className="muted">{t.noFigures}</p>;
    const rest = rows.slice(limit);
    const max = rows[0]?.n;

    return (
        <>
            <ul className="space-y-1">
                {rows.slice(0, limit).map((r) => (
                    <li key={r.href}>
                        <Link href={r.href} className="chart-row">
                            <span className="flex justify-between gap-4"><bdi className="min-w-0 break-words">{r.label}</bdi><strong>{r.n}</strong></span>
                            <Bar share={r.n / max} />
                        </Link>
                    </li>
                ))}
            </ul>
            {missing > 0 && <p className="muted mt-3">{t.notRecordedCount}: <strong>{missing}</strong></p>}
            {(rest.length > 0 || more) && (
                <p className="muted mt-3">
                    {rest.length > 0 && <>{t.othersTogether.replace(':count', String(rest.length))}: <strong>{rest.reduce((sum, r) => sum + r.n, 0)}</strong>{more && ' · '}</>}
                    {more && <Link className="link" href={more}>{t.fullReport}</Link>}
                </p>
            )}
        </>
    );
}

/** One column per year, with empty years kept, so a gap looks like a gap. Time runs left to right in both languages. */
export function YearColumns({ years, span = 30 }: { years: NonNullable<Table['years']>; span?: number }) {
    const { t } = useApp();
    if (years.length === 0) return <p className="muted">{t.noFigures}</p>;
    const last = years[years.length - 1].year;
    const first = Math.max(years[0].year, last - span + 1);
    const found = new Map(years.map((y) => [y.year, y]));
    const shown = Array.from({ length: last - first + 1 }, (_, i) => found.get(first + i) ?? { year: first + i, n: 0, href: '' });
    const max = Math.max(...shown.map((y) => y.n));
    const earlier = years.filter((y) => y.year < first).reduce((sum, y) => sum + y.n, 0);

    return (
        <>
            <div dir="ltr" style={{ maxWidth: shown.length * 30 }}>
                <p className="muted text-sm">{max}</p>
                <div className="chart-years">
                    {shown.map((y, i) => {
                        const label = `${y.year}: ${y.n}`;
                        const side = i < shown.length / 2 ? 'start' : 'end';
                        const inside = <><span className="chart-column" style={{ height: `${(y.n / max) * 100}%` }} /><span className="chart-tip" data-side={side} aria-hidden="true">{label}</span></>;

                        return y.n > 0 ? <Link key={y.year} href={y.href} aria-label={label} className="chart-year">{inside}</Link> : <span key={y.year} className="chart-year" />;
                    })}
                </div>
                <div className="muted flex justify-between text-sm"><span>{first}</span>{last > first && <span>{last}</span>}</div>
            </div>
            {earlier > 0 && <p className="muted mt-2">{t.earlierYears.replace(':year', String(first))}: <strong>{earlier}</strong></p>}
        </>
    );
}

export function FigureTable({ table, note, chart }: { table: Table; note?: string; chart?: boolean }) {
    const { t, day } = useApp();
    const max = Math.max(1, ...table.rows.map((r) => r.cells[0]?.n ?? 0));

    return (
        <Card title={table.title}>
            {chart && table.years && table.years.length > 1 && <div className="mb-5"><YearColumns years={table.years} /></div>}
            {table.rows.length === 0 ? <p className="muted">{t.noFigures}</p> : (
                <div className="relative overflow-x-auto">
                    <table className="table figures">
                        <thead><tr><th><span className="sr-only">{table.title}</span></th>{table.columns.map((c) => <th key={c}>{c}</th>)}{table.columns.length === 1 && <th className="w-2/5" aria-hidden="true" />}</tr></thead>
                        <tbody>
                            {table.rows.map((r, i) => (
                                <tr key={i}>
                                    <th scope="row">{r.href ? <Link className="link" href={r.href}><bdi>{r.label}</bdi></Link> : <bdi>{r.label}</bdi>}{r.info && <span className="muted block font-normal">{r.info}{r.on && ` · ${day(r.on)}`}</span>}</th>
                                    {r.cells.map((c, j) => <td key={j}><Figure cell={c} /></td>)}
                                    {table.columns.length === 1 && <td aria-hidden="true"><Bar share={(r.cells[0].n ?? 0) / max} /></td>}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            {note && table.rows.length > 0 && <p className="muted mt-3 text-sm">{note}</p>}
        </Card>
    );
}
