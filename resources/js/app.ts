import 'v-calendar/style.css';
import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { i18nVue } from 'laravel-vue-i18n';
import { createApp, DefineComponent, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import VueApexCharts from 'vue3-apexcharts';

import dayjs from 'dayjs';
import customParseFormat from 'dayjs/plugin/customParseFormat';
import localizedFormat from 'dayjs/plugin/localizedFormat';

import enLocale from 'dayjs/locale/en';
import ptBrLocale from 'dayjs/locale/pt-br';

dayjs.extend(localizedFormat);
dayjs.extend(customParseFormat);

dayjs.locale('en', enLocale);
dayjs.locale('pt', ptBrLocale);

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const allLangs = import.meta.glob('../../lang/**/*.json', { eager: true });

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob<DefineComponent>('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(VueApexCharts)
            .use(ZiggyVue)
            .use(i18nVue, {
                lang: props.initialPage.props.locale as string,
                resolve: (lang: string) => {
                    const searchLang = lang
                        .replace('php_', '')
                        .replace('-', '_')
                        .toLowerCase();
                    const finalMessages = {};

                    Object.keys(allLangs).forEach((path) => {
                        if (path.toLowerCase().includes('/lang/en/')) {
                            const content: any =
                                (allLangs[path] as any).default ||
                                allLangs[path];
                            Object.assign(finalMessages, content);
                        }
                    });

                    Object.keys(allLangs).forEach((path) => {
                        if (
                            path.toLowerCase().includes(`/lang/${searchLang}/`)
                        ) {
                            const content: any =
                                (allLangs[path] as any).default ||
                                allLangs[path];
                            Object.assign(finalMessages, content);
                        }
                    });

                    return finalMessages;
                },
            })
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});
