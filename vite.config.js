import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/spa.js',
                // Entrada avulsa para as cascas que não carregam o spa.js (docs da API, telas de
                // autenticação). Nas que carregam, o motion entra importado pelo spa.js — incluir
                // as duas entradas na mesma página criaria duas instâncias do runtime.
                'resources/js/motion.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
