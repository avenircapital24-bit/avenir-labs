import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const dashboardPagePrefixes = ['Admin/', 'Mitra/'];

const applyPageFontScope = (pageName) => {
    const isDashboardPage = dashboardPagePrefixes.some((prefix) => pageName.startsWith(prefix));
    document.documentElement.classList.toggle('avenir-standard-font', !isDashboardPage);
};

const savedTheme = localStorage.getItem('avenir-theme');
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
document.documentElement.dataset.theme = savedTheme || (prefersDark ? 'dark' : 'light');

// Windows commonly renders CSS pixels at a larger physical size when display
// scaling is enabled. Keep the app's rem-based density comparable with the
// default 100% Linux desktop without changing browser zoom or viewport width.
const isWindows = /Windows/i.test(window.navigator.userAgent);
const hasWindowsDisplayScaling = isWindows && window.devicePixelRatio > 1.1;
document.documentElement.classList.toggle('windows-dpi-scaled', hasWindowsDisplayScaling);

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
    resolve: (name) => {
        applyPageFontScope(name);

        return resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        );
    },
    setup({ el, App, props, plugin }) {
        // A verification link is commonly opened in a separate mail tab. Share
        // its successful activation with any tab still showing the prompt.
        if (new URLSearchParams(window.location.search).get('verified') === '1') {
            const signal = {
                userId: props.initialPage?.props?.auth?.user?.id ?? null,
                verifiedAt: Date.now(),
            };

            localStorage.setItem('avenir:email-verified', JSON.stringify(signal));

            if ('BroadcastChannel' in window) {
                const channel = new BroadcastChannel('avenir:email-verified');
                channel.postMessage(signal);
                channel.close();
            }

            window.history.replaceState({}, document.title, window.location.pathname + window.location.hash);
        }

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
