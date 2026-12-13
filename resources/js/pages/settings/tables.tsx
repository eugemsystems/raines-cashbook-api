import { Head } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/tables';
import { Spinner } from '@tailux/components/ui';

export default function Tables() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Data table settings" />

            <SettingsSection
                title="Data tables"
                description="Defaults for every data table in the app. Anyone can still pick their own rows-per-page and visible columns on a table — those choices are remembered per person and take priority over these defaults."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Pagination"
                        description="How many rows a table shows per page until someone changes it."
                        fields={settings.tables}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

Tables.layout = {
    breadcrumbs: [
        {
            title: 'Data tables',
            href: edit(),
        },
    ],
};
