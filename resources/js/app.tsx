import '../css/app.css';

import { createInertiaApp, router, type ResolvedComponent } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'TechNiPos';

// Match only Inertia page entrypoints (excludes drawers, modals, charts & tab subcomponents)
const pageModules = import.meta.glob<ResolvedComponent>([
    './pages/*/*.tsx',
    '!./pages/*/*Drawer.tsx',
    '!./pages/*/*Modal.tsx',
    '!./pages/*/*Manager.tsx',
    '!./pages/*/*Print.tsx',
    '!./pages/*/*Chart.tsx',
]);

// Ensure prefetched GET responses never serve stale data after any mutation
router.on('finish', (event) => {
    const visit = event.detail.visit;
    if (visit.method !== 'get' && !visit.cancelled && !visit.interrupted) {
        router.flushAll();
    }
});

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) => resolvePageComponent<ResolvedComponent>(`./pages/${name}.tsx`, pageModules),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    defaults: {
        prefetch: {
            cacheFor: '30s',
            hoverDelay: 60,
        },
    },
    progress: {
        delay: 100,
        color: '#10B981',
        showSpinner: false,
    },
});
