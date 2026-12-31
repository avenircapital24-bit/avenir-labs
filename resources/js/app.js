import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { formatEditorialTitle } from '@/Utils/editorialTitle';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const HOME_TITLE = 'AvenirLabs | Terminal Saham & Riset Ekuitas Indonesia';

const savedTheme = localStorage.getItem('avenir-theme');
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
document.documentElement.dataset.theme = savedTheme || (prefersDark ? 'dark' : 'light');

const isWindows = /Windows/i.test(window.navigator.userAgent);
const hasWindowsDisplayScaling = isWindows && window.devicePixelRatio > 1.1;
document.documentElement.classList.toggle('windows-dpi-scaled', hasWindowsDisplayScaling);

// Auto reload page if dynamic Vite chunk fails to load after deployment
window.addEventListener('vite:preloadError', (event) => {
    console.warn('Vite preload error detected, reloading page to get fresh assets...');
    window.location.reload();
});

window.addEventListener('error', (e) => {
    const msg = (e && e.message) ? e.message.toLowerCase() : '';
    if (
        msg.includes('dynamically imported module') ||
        msg.includes('failed to fetch dynamically imported module') ||
        msg.includes('error loading dynamically imported module') ||
        msg.includes('importing a module script failed') ||
        msg.includes('loading chunk')
    ) {
        console.warn('Chunk load error detected, reloading page to get fresh assets...');
        window.location.reload();
    }
}, true);

window.addEventListener('unhandledrejection', (e) => {
    const reason = e?.reason?.message || String(e?.reason || '');
    if (reason && /dynamically imported module/i.test(reason)) {
        console.warn('Unhandled dynamic import rejection detected, reloading...');
        window.location.reload();
    }
});

router.on('exception', (event) => {
    if (event.detail.error?.message && /dynamically imported module/i.test(event.detail.error.message)) {
        window.location.reload();
    }
});

const firedGa4EventIds = new Set();
const trackFlashGa4Event = (page) => {
    const ga4Event = page?.props?.flash?.ga4_event;
    if (!ga4Event?.name || !ga4Event.id || typeof window.gtag !== 'function') return;
    if (firedGa4EventIds.has(ga4Event.id)) return;
    const key = `avenir:ga4:${ga4Event.id}`;
    try {
        if (window.sessionStorage.getItem(key)) return;
    } catch {
        // Storage may be blocked; still deduplicate within this page instance.
    }
    window.gtag('event', ga4Event.name, ga4Event.params || {});
    firedGa4EventIds.add(ga4Event.id);
    try {
        window.sessionStorage.setItem(key, '1');
    } catch {
        // ponytail: tab-local deduplication; use a durable queue only if delivery guarantees are needed.
    }
};

let isInitialPageLoad = true;
router.on('navigate', (event) => {
    trackFlashGa4Event(event?.detail?.page);

    if (isInitialPageLoad) {
        isInitialPageLoad = false;
        return;
    }
    const urlPath = event?.detail?.page?.url || window.location.pathname + window.location.search;
    if (String(urlPath).startsWith('/admin')) return;
    if (typeof window.gtag === 'function') {
        window.gtag('event', 'page_view', {
            page_path: urlPath,
            page_location: window.location.href,
            page_title: document.title,
        });
    }
});

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        // Beranda saja: judul AvenirLabs dipertahankan apa adanya (tanpa akhiran nama aplikasi lama).
        if (title === HOME_TITLE || [
            'Avenir Terminal | Data Saham, Fundamental dan Valuasi',
            'Technical Labs AvenirLabs | Analisis Teknikal dan Backtest Saham',
            'Dashboard Makro AvenirLabs | Indikator Ekonomi Indonesia dan Global',
            'Ownership Intelligence | Peta Pemegang Saham dan Pengendali Emiten',
        ].includes(title)) return title;
        if (title.includes(appName)) return title;
        return `${title} | ${appName}`;
    },
    resolve: (name) => resolvePageComponent(
        `./Pages/${name}.vue`,
        import.meta.glob('./Pages/**/*.vue'),
    ),
    setup({ el, App, props, plugin }) {
        trackFlashGa4Event(props.initialPage);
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
        const app = createApp({ render: () => h(App, props) });
        app.config.globalProperties.$formatEditorialTitle = formatEditorialTitle;

        return app
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#10b981',
        showSpinner: true,
    },
});
