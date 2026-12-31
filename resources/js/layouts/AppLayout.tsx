import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import LanguageSwitch from '@/components/LanguageSwitch';
import { useApp } from '@/lib/app';
import { useDocumentDirection } from './shared';

export default function AppLayout({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
    const { t, auth, flash, can } = useApp();
    const { url } = usePage();
    const [open, setOpen] = useState(false);
    useDocumentDirection();

    const links: [string, string, boolean][] = [
        ['/dashboard', t.dashboard, true],
        ['/people', t.people, can('people.view')],
        ['/alumni', t.alumni, can('people.view')],
        ['/events', t.events_, can('events.view')],
        ['/messaging/campaigns', t.messaging, can('campaigns.manage')],
        [can('people.view') && can('reports.view') ? '/reports/people' : '/reports/campaigns', t.reports, (can('people.view') && can('reports.view')) || can('campaigns.manage')],
        ['/imports', t.imports, can('people.view') && can('imports.create')],
        ['/duplicates', t.duplicates, can('people.view') && can('people.merge')],
        ['/organisation', t.organisation, can('organisation.view')],
        ['/setup/departments', t.setup, can('organisation.manage')],
        ['/users', t.users, can('users.view')],
        ['/roles', t.roles, can('roles.manage')],
        ['/activity/audit', t.audit, can('audit.view')],
        ['/activity/sign-ins', t.signIns, can('audit.view')],
    ];

    return (
        <div className="min-h-screen border-t-[10px] border-[var(--color-accent)] lg:grid lg:grid-cols-[250px_minmax(0,1fr)] print:block print:border-0">
            <Head title={title} />
            <a href="#content" className="btn sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-10">{t.skip}</a>

            <aside className="print:hidden bg-[var(--color-primary-strong)] p-4 text-[var(--color-text-on-brand)]">
                <div className="flex items-center justify-between gap-3">
                    <span role="img" aria-label="معہد الخلیل الاسلامی" className="wordmark w-[190px]" />
                    <button type="button" className="rounded-[var(--radius-md)] border border-current px-3 py-1 lg:hidden" aria-expanded={open} aria-controls="nav" onClick={() => setOpen(!open)}>{t.menu}</button>
                </div>
                <nav id="nav" aria-label={t.menu} className={`${open ? 'block' : 'hidden'} mt-4 space-y-1 lg:block`}>
                    {auth?.secured && links.filter(([, , show]) => show).map(([href, label]) => (
                        <Link key={href} href={href} className="nav-link display" aria-current={url.startsWith(href.match(/^\/(setup|messaging|reports)/)?.[0] ?? href) ? 'page' : undefined}>{label}</Link>
                    ))}
                    <Link href="/account" className="nav-link display" aria-current={url.startsWith('/account') ? 'page' : undefined}>{t.account}</Link>
                </nav>
            </aside>

            <div className="min-w-0">
                <header className="print:hidden flex flex-wrap items-center justify-between gap-3 border-b border-[var(--color-border)] bg-[var(--color-surface)] px-5 py-3">
                    <LanguageSwitch />
                    <div className="flex items-center gap-4">
                        <bdi>{auth?.name}</bdi>
                        <button type="button" className="link" onClick={() => router.post('/logout')}>{t.signOut}</button>
                    </div>
                </header>
                <main id="content" className="print:max-w-none print:p-0 mx-auto max-w-6xl space-y-5 p-5">
                    <span aria-hidden="true" className="wordmark !hidden w-[220px] text-[var(--color-primary-strong)] print:!inline-block" />
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h1>{title}</h1>
                        {actions}
                    </div>
                    {flash && t.flash[flash] && <p role="status" className="print:hidden notice notice-success">✓ {t.flash[flash]}</p>}
                    {children}
                </main>
            </div>
        </div>
    );
}
