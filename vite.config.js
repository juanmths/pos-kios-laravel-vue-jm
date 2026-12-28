import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
        VitePWA({
            registerType: 'autoUpdate',
            injectRegister: null,
            outDir: 'public/build',
            buildBase: '/build/',
            scope: '/',
            manifest: {
                name: 'POS Kios',
                short_name: 'POS Kios',
                description: 'Aplikasi Kasir POS Kios Sembako Offline-First',
                theme_color: '#2563EB',
                background_color: '#F8FAFC',
                display: 'standalone',
                start_url: '/pos',
                scope: '/',
                lang: 'id',
                icons: [
                    {
                        src: '/icons/icon-192.png',
                        sizes: '192x192',
                        type: 'image/png',
                        purpose: 'any maskable',
                    },
                    {
                        src: '/icons/icon-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'any maskable',
                    },
                ],
            },
            workbox: {
                globDirectory: 'public/build',
                globPatterns: ['**/*.{js,css,woff2,svg,png}'],
                navigateFallback: null,
                runtimeCaching: [
                    {
                        urlPattern: ({ url, request }) =>
                            request.mode === 'navigate' && url.pathname.startsWith('/pos'),
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'pos-pages',
                            networkTimeoutSeconds: 4,
                            expiration: {
                                maxEntries: 5,
                                maxAgeSeconds: 60 * 60 * 24 * 7,
                            },
                        },
                    },
                ],
            },
        }),
    ],
});
