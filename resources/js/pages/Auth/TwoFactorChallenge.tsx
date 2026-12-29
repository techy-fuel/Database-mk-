import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Field } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useApp } from '@/lib/app';

export default function TwoFactorChallenge() {
    const { t } = useApp();
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '', recovery_code: '' });

    return (
        <GuestLayout title={t.twoFactorTitle}>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/two-factor-challenge', { onError: () => form.reset() }); }}>
                <p>{recovery ? t.recoveryPrompt : t.twoFactorPrompt}</p>
                {recovery ? (
                    <Field key="r" label={t.recoveryCode} dir="ltr" autoComplete="off" autoFocus required value={form.data.recovery_code} error={form.errors.recovery_code} onChange={(e) => form.setData('recovery_code', e.target.value)} />
                ) : (
                    <Field key="c" label={t.code} dir="ltr" inputMode="numeric" autoComplete="one-time-code" autoFocus required value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value)} />
                )}
                <button className="btn w-full" disabled={form.processing}>{t.verify}</button>
                <button type="button" className="link" onClick={() => { setRecovery(!recovery); form.reset(); form.clearErrors(); }}>{recovery ? t.useCode : t.useRecovery}</button>
            </form>
        </GuestLayout>
    );
}
