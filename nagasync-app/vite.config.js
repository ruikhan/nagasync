import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.js',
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
    ],
    build: {
        cssCodeSplit: true,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules')) {
                        if (id.includes('lucide-vue-next')) return 'vendor-icons';
                        if (id.includes('@inertiajs')) return 'vendor-inertia';
                        if (id.includes('/vue/') || id.includes('@vue/')) return 'vendor-vue';
                        if (id.includes('axios')) return 'vendor-http';
                    }
                },
            },
        },
    },
});
