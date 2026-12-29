import { Link } from '@inertiajs/react';
import { Card, Ltr, UnitName } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Unit } from '@/lib/app';

export default function Show({ unit, related }: { unit: Unit; related: Unit[] }) {
    const { t, unitName } = useApp();

    return (
        <AppLayout title={unitName(unit)} actions={<Link href="/organisation" className="btn btn-outline">{t.back}</Link>}>
            <Card>
                <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
                    <dt className="muted">{t.codeLabel}</dt><dd><Ltr>{unit.code}</Ltr></dd>
                    <dt className="muted">{t.status}</dt><dd>{unit.is_active ? t.active : t.inactive}</dd>
                    <dt className="muted">{t.relatedBranches}</dt>
                    <dd>{related.length === 0 ? t.noBranches : <ul>{related.map((b) => <li key={b.id}><UnitName unit={b} /></li>)}</ul>}</dd>
                </dl>
            </Card>
        </AppLayout>
    );
}
