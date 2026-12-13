import { useEffect, useState } from 'react';
import { api } from '@/lib/api';

/**
 * The names of every role that exists (custom ones included) for the role
 * pickers and filters — never a hardcoded list, so a role an admin creates
 * shows up everywhere immediately.
 */
export function useRoleOptions(): string[] {
    const [roles, setRoles] = useState<string[]>([]);

    useEffect(() => {
        void (async () => {
            try {
                const { data } = await api.get<{ data: string[] }>('/admin/role-options');
                setRoles(data);
            } catch {
                // No permission to list roles — the pickers just stay empty.
            }
        })();
    }, []);

    return roles;
}
