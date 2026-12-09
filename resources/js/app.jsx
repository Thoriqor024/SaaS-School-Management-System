import '../css/app.css';
import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { setCsrfToken } from './lib/http';

const pages = import.meta.glob('./Pages/**/*.jsx', { eager: true });

createInertiaApp({
    resolve: (name) => {
        const page = pages[`./Pages/${name}.jsx`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page;
    },
    setup({ el, App, props }) {
        // Setiap respons Inertia membawa token CSRF terbaru. Simpan ke tag meta
        // supaya permintaan fetch memakai token yang masih berlaku.
        setCsrfToken(props.initialPage.props.csrfToken);
        router.on('success', (event) => setCsrfToken(event.detail.page.props.csrfToken));

        createRoot(el).render(<App {...props} />);
    },
    title: (title) => (title ? `${title} · SiswaHub` : 'SiswaHub'),
    progress: {
        color: '#4f46e5',
        showSpinner: false,
    },
});
