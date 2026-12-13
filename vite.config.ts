import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                    // Avoids an optional `fontaine` dependency; the generated
                    // fallback faces are good enough for the admin UI.
                    optimizedFallbacks: false,
                }),
            ],
        }),
        // SSR is disabled until there is a Node SSR server to talk to. This
        // also stops the plugin from treating app.tsx as an SSR entry.
        inertia({ ssr: false }),
        react(),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
