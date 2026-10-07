import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { registerServiceWorker } from '@/offline/serviceWorker';

const appName = import.meta.env.VITE_APP_NAME || 'Guyub';
const pages = import.meta.glob('./Pages/**/*.vue');

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: async (name) => {
        const page = pages[`./Pages/${name}.vue`];

        if (!page) {
            throw new Error(`Halaman tidak ditemukan: ${name}`);
        }

        return (await page()).default;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: {
        color: '#1F5C3F',
    },
});

// Layar petugas ronda tetap bisa dibuka tanpa sinyal (lihat public/sw.js).
registerServiceWorker();
