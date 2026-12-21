import { resolve } from 'node:path';
import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    define: {
        'process.env.NODE_ENV': JSON.stringify('production'),
    },
    plugins: [
        vue({
            template: {
                compilerOptions: {
                    isCustomElement: (tag) => tag.startsWith('dengr-'),
                },
            },
        }),
    ],
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        cssCodeSplit: false,
        lib: {
            entry: resolve(__dirname, 'src/index.js'),
            name: 'DPanelThemeBundle',
            formats: ['iife'],
            fileName: () => 'theme.js',
        },
        rollupOptions: {
            // Share dPanel's Vue, Inertia and vue-i18n runtimes via window.DPanel.
            external: ['vue', '@inertiajs/vue3', 'vue-i18n'],
            output: {
                globals: {
                    vue: 'DPanel.Vue',
                    '@inertiajs/vue3': 'DPanel.inertia',
                    'vue-i18n': 'DPanel.i18n',
                },
                assetFileNames: (assetInfo) => {
                    const name = assetInfo.names?.[0] || assetInfo.name || '';
                    if (name.endsWith('.css')) {
                        return 'theme.css';
                    }
                    return 'assets/[name]-[hash][extname]';
                },
            },
        },
    },
});
