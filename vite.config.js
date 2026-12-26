import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import gabung from './vite-gabung.js';

export default defineConfig({
    plugins: [
        gabung(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/css/admin-cms/dash.css',
                'resources/js/admin-cms/dashboard.js',
                'resources/js/admin-cms/mitra.js',
                'resources/css/admin-cms/form.css',
                'resources/js/admin-cms/form.js',
                'resources/js/admin-cms/email-alat.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    build: {
        copyPublicDir: false,
        emptyOutDir: false,
    },
    server: {
        host: '127.0.0.1',
        port: 5173,
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**', '**/public/js/avenir-terminal-data*.js'],
        },
    },
});
