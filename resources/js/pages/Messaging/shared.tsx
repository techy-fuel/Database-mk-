import { Link, usePage } from '@inertiajs/react';
import { useApp } from '@/lib/app';

export type Template = { id: number; name: string; channel: string; language: string; purpose: string; subject: string | null; body: string };
export type Choices = { segments: { id: number; name: string }[]; templates: Template[]; events: { id: number; title: string }[] };

export function Tabs() {
    const { t, can } = useApp();
    const { url } = usePage();
    const approver = can('campaigns.approve');
    const tabs: [string, string, boolean][] = [
        ['campaigns', t.campaigns, true], ['audiences', t.audiences_, true], ['templates', t.templates, true], ['opt-outs', t.optOuts, approver], ['settings', t.channels, approver],
    ];

    return (
        <nav aria-label={t.messaging} className="flex flex-wrap gap-2">
            {tabs.filter(([, , show]) => show).map(([path, label]) => {
                const here = url.startsWith(`/messaging/${path}`);

                return <Link key={path} href={`/messaging/${path}`} className={`btn ${here ? '' : 'btn-outline'}`} aria-current={here ? 'page' : undefined}>{label}</Link>;
            })}
        </nav>
    );
}

/** Text as people will read it, in the direction of its language. */
export function MessageText({ language, subject, body, footer }: { language: string; subject?: string | null; body: string; footer?: string | null }) {
    const urdu = language === 'ur';

    return (
        <div lang={language} dir={urdu ? 'rtl' : 'ltr'} style={urdu ? { fontFamily: 'var(--font-ui-ur)' } : undefined} className="max-w-xl rounded-[var(--radius-md)] border border-[var(--color-border)] bg-[var(--color-bg)] p-4">
            {subject && <p className="mb-2"><strong>{subject}</strong></p>}
            <p className="break-words whitespace-pre-wrap">{body}</p>
            {footer && <p className="muted mt-2 text-sm">{footer}</p>}
        </div>
    );
}
