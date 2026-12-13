import { useCallback, useEffect, useState } from 'react';
import { SettingsSubsection } from '@/components/settings-section';
import { api } from '@/lib/api';
import { Select, Spinner } from '@tailux/components/ui';

const layouts = [
    { value: 'sideblock', label: 'Sideblock' },
    { value: 'main-layout', label: 'Main Layout' },
];

/**
 * Admin-only: which theme layout each role lands on by default (build
 * plan's "configurable per role" requirement) — see
 * SettingsService::roleLayoutDefaults()/updateRoleLayoutDefaults() and the
 * `/settings/system/layouts` endpoints this talks to. A user can still
 * personally switch layouts for themselves in the "Layout" section above;
 * this only seeds what a brand-new session for that role starts on.
 */
export default function RoleLayoutSettings() {
    const [roleLayouts, setRoleLayouts] = useState<Record<string, string>>(
        {},
    );
    const [loading, setLoading] = useState(true);
    const [savingRole, setSavingRole] = useState<string | null>(null);

    const fetchRoleLayouts = useCallback(async () => {
        setLoading(true);

        try {
            const { data } = await api.get<{ data: Record<string, string> }>(
                '/settings/system/layouts',
            );
            setRoleLayouts(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchRoleLayouts();
    }, [fetchRoleLayouts]);

    async function handleChange(role: string, layout: string) {
        setRoleLayouts((prev) => ({ ...prev, [role]: layout }));
        setSavingRole(role);

        try {
            await api.put<{ data: Record<string, string> }>(
                '/settings/system/layouts',
                { layouts: { [role]: layout } },
                { successMessage: `Default layout for ${role} saved.` },
            );
        } catch {
            void fetchRoleLayouts();
        } finally {
            setSavingRole(null);
        }
    }

    return (
        <SettingsSubsection
            title="Default layout by role"
            description="Choose which theme layout each role lands on the first time they sign in. Anyone can still switch their own layout above afterwards."
        >
            {loading ? (
                <div className="mt-4 flex justify-center py-4">
                    <Spinner />
                </div>
            ) : (
                <div className="mt-4 space-y-4">
                    {Object.entries(roleLayouts).map(([role, layout]) => (
                        <div
                            key={role}
                            className="grid grid-cols-1 md:grid-cols-3"
                        >
                            <p className="my-auto capitalize">{role}:</p>
                            <Select
                                classNames={{
                                    root: 'mt-1.5 flex-1 md:col-span-2 md:mt-0',
                                }}
                                data={layouts}
                                value={layout}
                                disabled={savingRole === role}
                                onChange={(e) =>
                                    handleChange(role, e.target.value)
                                }
                            />
                        </div>
                    ))}
                </div>
            )}
        </SettingsSubsection>
    );
}
