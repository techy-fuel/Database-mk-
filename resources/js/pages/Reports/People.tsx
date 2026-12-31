import { router } from '@inertiajs/react';
import { FigureTable, type Table } from '@/components/figures';
import { useOptionList, type Values } from '@/components/records';
import { Select, UnitName } from '@/components/ui';
import { useApp, type Unit } from '@/lib/app';
import { ReportPage } from './shared';

export default function People({ tables, filters, counted_at, options }: { tables: Table[]; filters: Values; counted_at: string; options: { departments: Unit[]; branches: Unit[] } }) {
    const { t } = useApp();
    const list = useOptionList();
    const set = (change: Values) => router.get('/reports/people', Object.fromEntries(Object.entries({ ...filters, ...change }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
    const chosen = (units: Unit[], id: string) => units.find((u) => String(u.id) === String(id));
    const department = chosen(options.departments, filters.department);
    const branch = chosen(options.branches, filters.branch);
    const notes: Record<string, string> = { department: t.countedInEach, branch: t.countedInEach, summary: t.formerHelp };

    return (
        <ReportPage title={t.peopleReport} path="/reports/people" filters={filters} counted={counted_at}
            summary={<>{department ? <UnitName unit={department} /> : t.anyDepartment} · {branch ? <UnitName unit={branch} /> : t.anyBranch}</>}>
            <div className="card grid gap-4 p-4 sm:grid-cols-2 print:hidden">
                <Select label={t.department} value={filters.department ?? ''} onChange={(e) => set({ department: e.target.value })}><option value="">{t.anyDepartment}</option>{list(options.departments, String(filters.department ?? ''))}</Select>
                <Select label={t.branch} value={filters.branch ?? ''} onChange={(e) => set({ branch: e.target.value })}><option value="">{t.anyBranch}</option>{list(options.branches, String(filters.branch ?? ''))}</Select>
            </div>
            {tables.map((table) => <FigureTable key={table.key} table={table} note={notes[table.key]} chart />)}
        </ReportPage>
    );
}
