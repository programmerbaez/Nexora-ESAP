import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { NotificacionesProvider } from '@/components/empresa/notificaciones';
import { TemaProvider } from '@/hooks/tema';

void createInertiaApp({
    title: (title) => title ? `${title} · Nexora ERP` : 'Nexora ERP',
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        createRoot(el).render(
            <TemaProvider>
                <NotificacionesProvider><App {...props} /></NotificacionesProvider>
            </TemaProvider>,
        );
    },
});
