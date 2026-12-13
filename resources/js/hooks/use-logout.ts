import { router } from '@inertiajs/react';
import { api } from '@/lib/api';

export function useLogout() {
    return async function logout() {
        try {
            await api.post('/auth/logout');
        } finally {
            router.flushAll();
            router.visit('/login');
        }
    };
}
