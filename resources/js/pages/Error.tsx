import { Link } from '@inertiajs/react';
import GuestLayout from '@/layouts/GuestLayout';
import { useApp } from '@/lib/app';

export default function ErrorPage({ status }: { status: number }) {
    const { t } = useApp();
    const [title, text] = {
        403: [t.error403, t.error403Text],
        404: [t.error404, t.error404Text],
        405: [t.error404, t.error404Text],
        429: [t.error429, t.error429Text],
    }[status] ?? [t.error500, t.error500Text];

    return (
        <GuestLayout title={title}>
            <p className="mb-4">{text}</p>
            <Link href="/dashboard" className="btn">{t.dashboard}</Link>
        </GuestLayout>
    );
}
