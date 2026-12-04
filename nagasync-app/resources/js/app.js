import '../css/app.css';
import './bootstrap';

import LoadingTransitionOverlay from '@/Components/LoadingTransitionOverlay.vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        return createApp({
            render: () => [
                h(App, props),
                h(LoadingTransitionOverlay),
            ],
        })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: false,
});

// Warm Inertia's in-memory page cache on pointer intent for near-instant transitions
if (typeof window !== 'undefined' && typeof router.prefetch === 'function') {
    const prefetched = new Set();
    const warmLink = (event) => {
        const anchor = event.target?.closest?.('a[href]');
        if (!anchor || anchor.target === '_blank' || anchor.hasAttribute('download')) return;
        const href = anchor.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:')) return;
        let url;
        try {
            url = new URL(href, window.location.origin);
        } catch {
            return;
        }
        if (url.origin !== window.location.origin || url.pathname === window.location.pathname) return;
        if (url.pathname.endsWith('/logout') || prefetched.has(url.href)) return;
        prefetched.add(url.href);
        try {
            router.prefetch(url.href, { method: 'get' }, { cacheFor: '20s' });
        } catch {
            // Ignore prefetch errors on offline or restricted routes
        }
        setTimeout(() => prefetched.delete(url.href), 20000);
    };
    document.addEventListener('pointerenter', warmLink, { capture: true, passive: true });
    document.addEventListener('touchstart', warmLink, { capture: true, passive: true });
}

if (typeof window !== 'undefined' && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Non-HTTPS local dev or browser privacy mode may block SW registration
        });
    });
}
