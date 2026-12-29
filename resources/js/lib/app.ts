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

export type Unit = { id: number; name_ur: string; name_en: string | null; code?: string; is_active?: boolean };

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
        unitName: (unit: Unit) => (locale === 'en' && unit.name_en ? unit.name_en : unit.name_ur),
    };
}
