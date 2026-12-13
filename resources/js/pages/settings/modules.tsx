import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import SettingsSection, { SettingsDivider } from '@/components/settings-section';
import { api } from '@/lib/api';
import { edit } from '@/routes/modules';
import { Badge, Checkbox, Spinner } from '@tailux/components/ui';

type Module = {
    key: string;
    label: string;
    description: string;
    always_on: boolean;
    enabled: boolean;
};

export default function Modules() {
    const [modules, setModules] = useState<Module[]>([]);
    const [loading, setLoading] = useState(true);
    const [busyKey, setBusyKey] = useState<string | null>(null);

    const fetchModules = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: Module[] }>('/settings/system/modules');
            setModules(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchModules();
    }, [fetchModules]);

    async function toggle(module: Module, enabled: boolean) {
        setBusyKey(module.key);

        try {
            await api.put(`/settings/system/modules/${module.key}`, { enabled });
            await fetchModules();
            // Re-read the shared `modules` prop so the sidebar hides/shows
            // the module's navigation straight away.
            router.reload({ only: ['modules', 'auth'] });
        } finally {
            setBusyKey(null);
        }
    }

    return (
        <>
            <Head title="Modules" />

            <SettingsSection
                title="Modules"
                description="Turn optional modules on or off. A disabled module's pages, routes and permissions disappear for everyone — including administrators — while every other module keeps working exactly as before. Role assignments are kept, so switching a module back on restores access."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    modules.map((module, index) => (
                        <div key={module.key}>
                            {index > 0 && <SettingsDivider />}
                            <div className="flex items-start justify-between gap-4 py-2">
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        <p className="dark:text-dark-100 text-sm font-medium text-gray-800">{module.label}</p>
                                        {module.always_on && (
                                            <Badge variant="soft" color="neutral">
                                                Always on
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">{module.description}</p>
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    {busyKey === module.key && <Spinner className="size-4" />}
                                    <Checkbox
                                        label={module.enabled ? 'Enabled' : 'Disabled'}
                                        checked={module.enabled}
                                        disabled={module.always_on || busyKey === module.key}
                                        onChange={(event) => toggle(module, event.target.checked)}
                                    />
                                </div>
                            </div>
                        </div>
                    ))
                )}
            </SettingsSection>
        </>
    );
}

Modules.layout = {
    breadcrumbs: [
        {
            title: 'Modules',
            href: edit(),
        },
    ],
};
