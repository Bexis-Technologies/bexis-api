import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

/**
 * Pages are eagerly globbed so the production build has no dynamic-import
 * surprises. Add a page by creating a file under resources/js/Pages; the
 * component name is its path without the extension (e.g. Auth/Login).
 */
const pages = import.meta.glob<{ default: ResolvedComponent }>('./Pages/**/*.tsx', {
    eager: true,
});

createInertiaApp({
    title: (title) => (title ? `${title} - Bexis` : 'Bexis'),

    resolve: (name) => {
        const page = pages[`./Pages/${name}.tsx`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page;
    },

    setup({ el, App, props }) {
        if (!el) {
            throw new Error('Inertia root element was not found.');
        }

        createRoot(el).render(<App {...props} />);
    },

    progress: {
        color: '#472AF8',
    },
});
