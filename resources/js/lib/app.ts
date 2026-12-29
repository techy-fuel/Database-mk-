import { usePage } from '@inertiajs/react';
import { en } from './en';
import { ur } from './ur';

export type Locale = 'en' | 'ur';

export type SharedProps = {
    locale: Locale;
    flash: string | null;
    auth: { id: number; name: string; permissions: string[]; secured: boolean } | null;
    errors: Record<string, string>;
    [key: string]: unknown;
};

export type Unit = { id: number; name_ur: string | null; name_en: string | null; code?: string; is_active?: boolean; is_main?: boolean };

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export function useApp() {
    const { locale, auth, flash } = usePage<SharedProps>().props;
    const t = locale === 'ur' ? ur : en;

    return {
        t,
        locale,
        auth,
        flash,
        can: (permission: string) => auth?.permissions.includes(permission) ?? false,
        // Latin digits in both languages, so numbers copy and compare reliably.
        date: (value: string | null) =>
            value
                ? new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
                : t.never,
        day: (value: string | null) =>
            value ? new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-GB', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(value)) : '—',
        // The calendar used in Pakistan can differ from this calculated date by a day, so it is only shown, never stored.
        hijri: (value: string | null) =>
            value ? new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK-u-ca-islamic-umalqura-nu-latn' : 'en-GB-u-ca-islamic-umalqura', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(value)) : '',
        // Event times are the institution's local time, whatever clock the reader's device uses.
        moment: (value: string | null) =>
            value ? new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'UTC' }).format(new Date(`${value}Z`)) : '',
        country: (code: string) => new Intl.DisplayNames([locale === 'ur' ? 'ur' : 'en'], { type: 'region' }).of(code) ?? code,
        unitName: (unit: Unit) => ((locale === 'en' ? unit.name_en || unit.name_ur : unit.name_ur || unit.name_en) ?? ''),
    };
}
