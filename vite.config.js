import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/base.css',
                'resources/css/layout.css',
                'resources/css/components.css',
                'resources/js/csrf.js',
                'resources/js/app.js',
                'resources/js/product-form.js',
                'resources/js/account-transfer.js',
                'resources/js/stock-adjustment.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
