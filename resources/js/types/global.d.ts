import '@inertiajs/core';
import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            modules: string[];
            tableDefaults: { pageSize: number; pageSizes: number[] };
            logoUrl: string | null;
            logoUrlDark: string | null;
            faviconUrl: string | null;
            recaptchaSiteKey: string | null;
            defaultLayout: 'sideblock' | 'main-layout';
            apiDocsEnabled: boolean;
            [key: string]: unknown;
        };
    }
}
