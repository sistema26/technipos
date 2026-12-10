import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor-react',
                            test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/,
                            priority: 30,
                        },
                        {
                            name: 'vendor-inertia',
                            test: /node_modules[\\/]@inertiajs[\\/]/,
                            priority: 25,
                        },
                        {
                            name: 'vendor-charts',
                            test: /node_modules[\\/](recharts|d3-|victory-vendor|decimal\.js-light|react-smooth|recharts-scale|es-toolkit|lodash|immer)[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-zod',
                            test: /node_modules[\\/]zod[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-icons',
                            test: /node_modules[\\/]lucide-react[\\/]/,
                            priority: 15,
                        },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
