import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LanguageSwitch from '@/components/LanguageSwitch';
import { useApp } from '@/lib/app';
import { useDocumentDirection } from './shared';

export default function GuestLayout({ title, children }: { title: string; children: ReactNode }) {
    const { t } = useApp();
    useDocumentDirection();

    return (
        <div className="flex min-h-screen flex-col border-t-[10px] border-[var(--color-accent)]">
            <Head title={title} />
            <div className="flex justify-end p-4"><LanguageSwitch /></div>
            <main className="mx-auto w-full max-w-md px-4 pb-16">
                <div className="mb-6 text-center">
                    <span role="img" aria-label="معہد الخلیل الاسلامی" className="wordmark mb-3 w-[280px] text-[var(--color-primary-strong)]" />
                    <p className="muted">{t.system}</p>
                </div>
                <div className="card p-6">
                    <h1 className="mb-4">{title}</h1>
                    {children}
                </div>
            </main>
        </div>
    );
}
