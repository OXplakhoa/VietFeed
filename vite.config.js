import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/admin.css', 'resources/css/newsstand.css', 'resources/css/study-reader.css', 'resources/css/tet.css', 'resources/js/app.js', 'resources/js/article.js', 'resources/js/admin.js', 'resources/js/newsstand.js', 'resources/js/study-reader.js', 'resources/js/tet.js'],
            refresh: true,
        }),
    ],
});
