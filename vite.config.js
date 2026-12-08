import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import i18n from 'laravel-vue-i18n/vite';
import AutoImport from 'unplugin-auto-import/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.ts',
            ssr: 'resources/js/ssr.ts',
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
        i18n(),
        AutoImport({
            imports: [
                {
                    vue: [
                        // importe aqui o que quiser auto-importar do vue, SEM 'h'
                        'ref', 'reactive', 'computed', 'watch', 'onMounted',
                    ],
                    'laravel-vue-i18n': ['getActiveLanguage', 'trans', '__'],
                    'dayjs': [['default', 'dayjs']],
                },
            ],
            ignore: ['h'],
            dts: 'resources/js/auto-imports.d.ts',
        }),
    ],
    server: {
        host: true,
        port: 5173,
        allowedHosts: true,
        cors: true,
        hmr: {
            clientPort: 5173,
        },
    },
});