import '@fontsource/kantumruy-pro/700.css';
import '@fontsource/noto-sans-khmer/400.css';
import '@fontsource/noto-sans-khmer/600.css';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { t } from './lib/i18n';

const pages = import.meta.glob('./Pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} · ${t('app_name')}` : t('app_name')),
    resolve: async (name) => (await pages[`./Pages/${name}.vue`]()).default,
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) }).use(plugin);
        app.config.globalProperties.t = t;
        app.mount(el);
    },
    progress: { color: '#2f80ed' },
});
