import { createInertiaApp } from '@inertiajs/react';
import { initializeTheme } from '@/hooks/use-appearance';
import TailuxAppLayout from '@/layouts/tailux/app-layout';
import TailuxAuthLayout from '@/layouts/tailux-auth-layout';
import TailuxSettingsLayout from '@/layouts/tailux/settings-layout';
import { initializeApi } from '@/lib/api';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return TailuxAuthLayout;
            case name.startsWith('settings/'):
                return [TailuxAppLayout, TailuxSettingsLayout];
            default:
                return TailuxAppLayout;
        }
    },
    strictMode: true,
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Fetch the Sanctum CSRF cookie once up front, so it's ready before the
// first mutating /api/v1 request (see resources/js/lib/api.ts).
initializeApi();
