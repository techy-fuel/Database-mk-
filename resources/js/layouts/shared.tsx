import { useEffect } from 'react';
import { useApp } from '@/lib/app';

/** The server sets lang and dir on first load; this keeps them right after in-page navigation. */
export function useDocumentDirection() {
    const { locale } = useApp();
    useEffect(() => {
        document.documentElement.lang = locale;
        document.documentElement.dir = locale === 'ur' ? 'rtl' : 'ltr';
    }, [locale]);
}
