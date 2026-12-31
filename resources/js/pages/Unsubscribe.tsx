import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Ltr } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useApp } from '@/lib/app';

export default function Unsubscribe({ purpose, address, url, done }: { purpose: string; address: string; url: string; done: string | null }) {
    const { t } = useApp();
    const [busy, setBusy] = useState(false);
    const send = (all: boolean) => router.post(url, { all }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <GuestLayout title={t.unsubscribeTitle}>
            <p className="mb-4"><Ltr>{address}</Ltr></p>
            {done ? <p role="status" className="notice notice-success">✓ {done === 'all' ? t.unsubscribedAll : t.unsubscribedPromo}</p> : (
                <div className="flex flex-col gap-3">
                    {purpose === 'promotional' && <button type="button" className="btn" disabled={busy} onClick={() => send(false)}>{t.stopPromo}</button>}
                    <button type="button" className={`btn ${purpose === 'promotional' ? 'btn-outline' : ''}`} disabled={busy} onClick={() => send(true)}>{t.stopAll}</button>
                </div>
            )}
        </GuestLayout>
    );
}
