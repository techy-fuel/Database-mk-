import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Card, ConfirmDialog, Field, Ltr, Submit } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useApp } from '@/lib/app';

type Props = {
    profile: { name: string; email: string };
    mustChangePassword: boolean;
    twoFactor: { required: boolean; enabled: boolean; pending: boolean };
    sessions: { current: boolean; ip: string | null; agent: string | null; lastActive: string }[];
};

export default function Account({ profile, mustChangePassword, twoFactor, sessions }: Props) {
    const { t } = useApp();

    return (
        <AppLayout title={t.account}>
            {mustChangePassword ? <p className="notice notice-warning">! {t.mustChange}</p>
                : twoFactor.required && !twoFactor.enabled && <p className="notice notice-warning">! {t.mustTwoFactor}</p>}
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <PasswordCard />
                {!mustChangePassword && <TwoFactorCard {...twoFactor} />}
                <ProfileCard {...profile} />
                <SessionsCard sessions={sessions} />
            </div>
        </AppLayout>
    );
}

function PasswordCard() {
    const { t } = useApp();
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <Card title={t.changePassword}>
            <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.put('/user/password', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                {form.wasSuccessful && <p role="status" className="notice notice-success">✓ {t.passwordChanged}</p>}
                <Field label={t.currentPassword} type="password" dir="ltr" autoComplete="current-password" required value={form.data.current_password} error={form.errors.current_password} onChange={(e) => form.setData('current_password', e.target.value)} />
                <Field label={t.newPassword} type="password" dir="ltr" autoComplete="new-password" required value={form.data.password} error={form.errors.password} onChange={(e) => form.setData('password', e.target.value)} />
                <Field label={t.repeatPassword} type="password" dir="ltr" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                <Submit busy={form.processing}>{t.changePassword}</Submit>
            </form>
        </Card>
    );
}

/** These endpoints answer 423 when the password must be confirmed again first. */
async function protectedJson<T>(url: string): Promise<T | null> {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (response.status === 423) {
        router.visit('/user/confirm-password');
        return null;
    }
    if (!response.ok) throw new Error(String(response.status));
    return response.json();
}

function TwoFactorCard({ required, enabled, pending }: Props['twoFactor']) {
    const { t } = useApp();
    const [setup, setSetup] = useState<{ svg: string; key: string } | null>(null);
    const [codes, setCodes] = useState<string[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [asking, setAsking] = useState(false);
    const form = useForm({ code: '' });

    const showCodes = () => protectedJson<string[]>('/user/two-factor-recovery-codes').then(setCodes, () => setFailed(true));

    useEffect(() => {
        if (!pending) return setSetup(null);
        protectedJson<{ svg: string }>('/user/two-factor-qr-code')
            .then(async (qr) => {
                const key = qr && (await protectedJson<{ secretKey: string }>('/user/two-factor-secret-key'));
                if (qr && key) setSetup({ svg: qr.svg, key: key.secretKey });
            })
            .catch(() => setFailed(true));
    }, [pending]);

    return (
        <Card title={t.twoFactorTitle}>
            <div className="space-y-3">
                {failed && <p role="alert" className="notice notice-error">✕ {t.loadFailed}</p>}
                {enabled && (
                    <>
                        <p className="notice notice-success">✓ {t.twoFactorOn}</p>
                        {codes && (
                            <div className="notice notice-warning">
                                <p>{t.saveCodes}</p>
                                <ul dir="ltr" className="mt-2 grid font-mono sm:grid-cols-2">{codes.map((c) => <li key={c}>{c}</li>)}</ul>
                            </div>
                        )}
                        <div className="flex flex-wrap gap-3">
                            {codes ? <button type="button" className="btn btn-outline" onClick={() => router.post('/user/two-factor-recovery-codes', {}, { preserveScroll: true, preserveState: true, onSuccess: showCodes })}>{t.newCodes}</button>
                                : <button type="button" className="btn btn-outline" onClick={showCodes}>{t.showCodes}</button>}
                            {!required && <button type="button" className="btn btn-outline" onClick={() => setAsking(true)}>{t.turnOff}</button>}
                        </div>
                    </>
                )}
                {!enabled && !pending && (
                    <>
                        <p>{t.twoFactorOffText}</p>
                        <button type="button" className="btn" onClick={() => router.post('/user/two-factor-authentication', {}, { preserveScroll: true })}>{t.setUp}</button>
                    </>
                )}
                {pending && setup && (
                    <form className="space-y-3" onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/user/confirmed-two-factor-authentication', { errorBag: 'confirmTwoFactorAuthentication', preserveScroll: true, preserveState: true, onSuccess: showCodes });
                    }}>
                        <p>{t.scan}</p>
                        <div className="w-fit bg-white p-2" dangerouslySetInnerHTML={{ __html: setup.svg }} />
                        <p>{t.setupKey}: <Ltr><code className="break-all">{setup.key}</code></Ltr></p>
                        <Field label={t.code} dir="ltr" inputMode="numeric" autoComplete="one-time-code" required value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value)} />
                        <Submit busy={form.processing}>{t.verify}</Submit>
                    </form>
                )}
            </div>
            <ConfirmDialog open={asking} danger title={t.turnOff} text={t.turnOffText} onConfirm={() => router.delete('/user/two-factor-authentication', { preserveScroll: true, onFinish: () => setAsking(false) })} onClose={() => setAsking(false)} />
        </Card>
    );
}

function ProfileCard({ name, email }: Props['profile']) {
    const { t } = useApp();
    const form = useForm({ name, email, current_password: '' });

    return (
        <Card title={t.profile}>
            <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.put('/account', { preserveScroll: true, onSuccess: () => form.reset('current_password') }); }}>
                <Field label={t.name} required value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Field label={t.email} type="email" dir="ltr" required value={form.data.email} error={form.errors.email} onChange={(e) => form.setData('email', e.target.value.toLowerCase())} />
                <Field label={t.currentPassword} type="password" dir="ltr" autoComplete="current-password" required value={form.data.current_password} error={form.errors.current_password} onChange={(e) => form.setData('current_password', e.target.value)} />
                <Submit busy={form.processing}>{t.save}</Submit>
            </form>
        </Card>
    );
}

function SessionsCard({ sessions }: { sessions: Props['sessions'] }) {
    const { t, date } = useApp();
    const form = useForm({ current_password: '' });

    return (
        <Card title={t.devices}>
            <ul className="divide-y divide-[var(--color-border)]">
                {sessions.map((s, i) => (
                    <li key={i} className="py-2">
                        <Ltr><span className="break-words">{s.agent}</span></Ltr>
                        <p className="muted">{s.current ? <span className="badge">{t.thisDevice}</span> : date(s.lastActive)} <Ltr>{s.ip}</Ltr></p>
                    </li>
                ))}
            </ul>
            {sessions.length > 1 && (
                <form className="mt-3 space-y-3" onSubmit={(e) => { e.preventDefault(); form.delete('/account/sessions', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                    <Field label={t.currentPassword} type="password" dir="ltr" autoComplete="current-password" required value={form.data.current_password} error={form.errors.current_password} onChange={(e) => form.setData('current_password', e.target.value)} />
                    <Submit busy={form.processing}>{t.endOthers}</Submit>
                </form>
            )}
        </Card>
    );
}
