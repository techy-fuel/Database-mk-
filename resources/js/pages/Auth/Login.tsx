import { useForm } from '@inertiajs/react';
import { Field } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useApp } from '@/lib/app';

export default function Login() {
    const { t } = useApp();
    const form = useForm({ email: '', password: '', remember: false });

    return (
        <GuestLayout title={t.signIn}>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); form.post('/login', { onFinish: () => form.reset('password') }); }}>
                <Field label={t.email} type="email" dir="ltr" autoComplete="username" autoFocus required value={form.data.email} error={form.errors.email} onChange={(e) => form.setData('email', e.target.value)} />
                <Field label={t.password} type="password" dir="ltr" autoComplete="current-password" required value={form.data.password} error={form.errors.password} onChange={(e) => form.setData('password', e.target.value)} />
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                    {t.remember}
                </label>
                <button className="btn w-full" disabled={form.processing}>{t.signIn}</button>
                <p className="muted">{t.forgot}</p>
            </form>
        </GuestLayout>
    );
}
