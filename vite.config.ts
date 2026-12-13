import { fileURLToPath, URL } from 'node:url';
import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

// Wayfinder builds its route helpers from `php artisan route:list`, and routes of a module that is switched off are
// not registered. The frontend imports the notes/todos helpers either way, so generate them with those modules on
// (this only affects the generated TypeScript, never which modules are enabled at runtime).
process.env.MODULE_NOTES_DEFAULT_ENABLED ??= 'true';
process.env.MODULE_TODOS_DEFAULT_ENABLED ??= 'true';
process.env.COACH_DEFAULT_ENABLED ??= 'true';

export default defineConfig({
    resolve: {
        alias: {
            '@tailux': fileURLToPath(
                new URL('./resources/js/tailux', import.meta.url),
            ),
        },
    },
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/tailux/index.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        // SSR is disabled: the whole Tailux theme (layout, colors, sidebar
        // state, etc.) is deliberately client-only, persisted per-browser in
        // localStorage — Node has no localStorage, so SSR can only guess at
        // it from the per-role server default, which permanently disagrees
        // with whatever a returning browser already has saved. That
        // guaranteed server/client mismatch is what was corrupting the
        // rendered page (see the "Hydration failed" error and the
        // main-panel/sidebar-panel className mismatch it reported).
        inertia({ ssr: false }),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        // Behind the local Traefik proxy (Docker): assets are served from this public https origin.
        ...(process.env.VITE_PUBLIC_ORIGIN
            ? {
                  origin: process.env.VITE_PUBLIC_ORIGIN,
                  cors: true,
                  allowedHosts: true,
                  hmr: {
                      host: new URL(process.env.VITE_PUBLIC_ORIGIN).hostname,
                      clientPort: 443,
                      protocol: 'wss',
                  },
              }
            : {}),
        watch: {
            // Docker on Windows does not pass file-change events into the container, so without polling the dev
            // server keeps serving the code it read when it started.
            ...(process.env.VITE_USE_POLLING
                ? { usePolling: true, interval: 1500, binaryInterval: 3000 }
                : {}),
            ignored: [
                '**/storage/**',
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
                '**/demots/**',
                '**/tests/**',
                '**/docs/**',
                '**/database/**',
                '**/public/build/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
            'resources/js/tailux/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/js/tailux/**',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            entryPoint: 'resources/css/tailux/index.css',
        },
    },
});
