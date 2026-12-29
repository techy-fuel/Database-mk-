import '@fontsource/noto-naskh-arabic/arabic-400.css';
import '@fontsource/noto-naskh-arabic/arabic-600.css';
import '@fontsource/noto-nastaliq-urdu/arabic-400.css';
import '@fontsource/noto-sans/latin-400.css';
import '@fontsource/noto-sans/latin-600.css';
import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

createInertiaApp({
    title: (title) => (title ? `${title} | معہد الخلیل الاسلامی` : 'معہد الخلیل الاسلامی'),
    resolve: async (name) => (await pages[`./pages/${name}.tsx`]()).default,
    setup: ({ el, App, props }) => createRoot(el!).render(<App {...props} />),
    progress: { color: '#d8a055' },
});
