import { Link, useForm } from '@inertiajs/react';
import { Card, Empty, Field, Pagination } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp, type Paginated } from '@/lib/app';

type Batch = { id: number; original_name: string; status: string; records_count: number; saved_count: number; created_at: string; uploader: string };

export default function Index({ batches }: { batches: Paginated<Batch> }) {
    const { t, date } = useApp();
    const { setData, post, processing, errors, data } = useForm<{ file: File | null }>({ file: null });

    return (
        <AppLayout title={t.imports}>
            <Card title={t.uploadFile}>
                <form className="flex flex-wrap items-start gap-4" onSubmit={(e) => { e.preventDefault(); post('/imports'); }}>
                    <div className="min-w-0 grow">
                        <Field label={t.file} type="file" accept=".xlsx,.csv" required error={errors.file} help={t.uploadHelp} onChange={(e) => setData('file', e.target.files?.[0] ?? null)} />
                    </div>
                    <button className="btn sm:mt-7" disabled={processing || !data.file}>{processing ? t.uploading : t.upload}</button>
                </form>
            </Card>
            <section className="card overflow-hidden">
                <h2 className="p-4">{t.importHistory}</h2>
                {batches.data.length === 0 ? <Empty>{t.noImports}</Empty> : (
                    <div className="relative overflow-x-auto">
                        <table className="table">
                            <thead><tr><th>{t.file}</th><th>{t.status}</th><th>{t.rowsLabel}</th><th>{t.savedRows}</th><th>{t.uploadedBy}</th><th>{t.when}</th></tr></thead>
                            <tbody>{batches.data.map((b) => (
                                <tr key={b.id}>
                                    <td>{b.status === 'discarded' ? <bdi>{b.original_name}</bdi> : <Link className="link" href={`/imports/${b.id}`}><bdi>{b.original_name}</bdi></Link>}</td>
                                    <td><span className={`badge ${['done', 'discarded'].includes(b.status) ? 'badge-off' : ''}`}>{t.importStatuses[b.status]}</span></td>
                                    <td>{b.records_count}</td><td>{b.saved_count}</td><td><bdi>{b.uploader}</bdi></td>
                                    <td className="whitespace-nowrap">{date(b.created_at)}</td>
                                </tr>
                            ))}</tbody>
                        </table>
                    </div>
                )}
                <Pagination page={batches} />
            </section>
        </AppLayout>
    );
}
