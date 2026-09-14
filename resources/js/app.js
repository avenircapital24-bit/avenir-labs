import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Auto reload page if dynamic Vite chunk fails to load after deployment
window.addEventListener('error', (e) => {
    if (e.message && (
        e.message.includes('Failed to fetch dynamically imported module') || 
        e.message.includes('Importing a module script failed') ||
        e.message.includes('Loading chunk')
    )) {
        console.warn('Chunk load error detected, reloading page to get fresh assets...');
        window.location.reload();
    }
}, true);

router.on('exception', (event) => {
    if (event.detail.error?.message?.includes('dynamically imported module')) {
        window.location.reload();
    }
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        window.__vue_mounted = true;
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#10b981',
        showSpinner: true,
    },
});
