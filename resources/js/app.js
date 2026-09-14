import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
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
