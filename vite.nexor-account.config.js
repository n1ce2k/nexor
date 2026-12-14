import { defineConfig } from 'vite';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

/**
 * Готовая сборка страниц кабинета в панели — vendor/n1ce2k/nexor-account/dist.
 *
 * Vue и vue-router в сборку не входят: страницы кабинета берут их у панели
 * ядра (window.Nexor.vendor), иначе на странице было бы две копии Vue.
 */
export default defineConfig({
    root: 'packages/nexor-account',
    plugins: [tailwindcss(), vue()],
    define: {
        'process.env.NODE_ENV': JSON.stringify('production'),
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        cssCodeSplit: false,
        lib: {
            entry: 'resources/js/panel.js',
            formats: ['iife'],
            name: 'NexorAccountPanel',
            fileName: () => 'panel.js',
            cssFileName: 'panel',
        },
        rollupOptions: {
            external: ['vue', 'vue-router'],
            output: {
                globals: {
                    vue: 'Nexor.vendor.vue',
                    'vue-router': 'Nexor.vendor.vueRouter',
                },
            },
        },
    },
});
