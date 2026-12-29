import { useForm } from '@inertiajs/react';
import { Field } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useApp } from '@/lib/app';

export default function ConfirmPassword() {
    const { t } = useApp();
    const form = useForm({ password: '' });

    return (
        <GuestLayout title={t.confirmTitle}>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/user/confirm-password', { onFinish: () => form.reset() }); }}>
                <p>{t.confirmText}</p>
                <Field label={t.password} type="password" dir="ltr" autoComplete="current-password" autoFocus required value={form.data.password} error={form.errors.password} onChange={(e) => form.setData('password', e.target.value)} />
                <button className="btn w-full" disabled={form.processing}>{t.continue}</button>
            </form>
        </GuestLayout>
    );
}
