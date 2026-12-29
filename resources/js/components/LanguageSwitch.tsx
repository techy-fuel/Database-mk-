import { router } from '@inertiajs/react';
import { useApp, type Locale } from '@/lib/app';

const languages: [Locale, string][] = [['en', 'English'], ['ur', 'اردو']];

export default function LanguageSwitch() {
    const { t, locale } = useApp();

    return (
        <div role="group" aria-label={t.language} className="flex gap-1">
            {languages.map(([code, label]) => (
                <button
                    key={code}
                    type="button"
                    lang={code}
                    aria-pressed={locale === code}
                    className={`rounded-[var(--radius-sm)] px-3 py-1 ${locale === code ? 'bg-[var(--color-primary-soft)] text-[var(--color-primary-strong)]' : 'muted hover:underline'}`}
                    onClick={() => locale !== code && router.post('/locale', { locale: code }, { preserveScroll: true, preserveState: true })}
                >
                    {label}
                </button>
            ))}
        </div>
    );
}
