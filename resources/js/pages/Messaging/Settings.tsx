import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Card, Ltr } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';
import { Tabs } from './shared';

type Props = {
    channels: { channel: string; live: boolean; wanted: boolean; missing: string[] }[]; webhook: string; consentAge: number;
    result: { channel: string; ok: boolean; detail: string } | null;
};

export default function Settings({ channels, webhook, consentAge, result }: Props) {
    const { t } = useApp();
    const [busy, setBusy] = useState(false);

    return (
        <AppLayout title={t.channels}>
            <Tabs />
            <p className="muted">{t.channelsHelp}</p>
            {channels.map((c) => (
                <Card key={c.channel} title={t.channelNames[c.channel]}>
                    <div className="space-y-3">
                        <p><span className={`badge ${c.live ? '' : 'badge-off'}`}>{c.live ? t.liveMode : t.testMode}</span> {c.live ? t.liveModeText : t.testModeChannel}</p>
                        {c.wanted && !c.live && <p className="notice notice-warning">! {t.liveIncomplete}</p>}
                        {!c.live && c.missing.length > 0 && <p>{t.missingSettings}: {c.missing.map((m, i) => <span key={m}>{i > 0 && ', '}<Ltr><code>{m}</code></Ltr></span>)}</p>}
                        {c.channel === 'whatsapp' && <p>{t.webhookAddress}: <Ltr><code className="break-all">{webhook}</code></Ltr></p>}
                        {result?.channel === c.channel && <p role="status" className={`notice ${result.ok ? 'notice-success' : 'notice-error'}`}><bdi>{result.detail}</bdi></p>}
                        {c.live && <button type="button" className="btn btn-outline" disabled={busy} onClick={() => router.post(`/messaging/settings/${c.channel}/check`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{c.channel === 'email' ? t.sendTestMail : t.checkConnection}</button>}
                    </div>
                </Card>
            ))}
            <Card title={t.consentRules}>
                <ul className="list-disc space-y-1 ps-5">{t.consentRuleList.map((rule) => <li key={rule}>{rule.replace(':age', String(consentAge))}</li>)}</ul>
            </Card>
        </AppLayout>
    );
}
