import { Head } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/compliance';
import { Spinner } from '@tailux/components/ui';

export default function Compliance() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Compliance settings" />

            <SettingsSection
                title="Compliance"
                description="Account lifecycle and data-retention policy."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Account deletion"
                        description="How long a deactivated account is kept before it's permanently deleted."
                        fields={settings.compliance}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

Compliance.layout = {
    breadcrumbs: [
        {
            title: 'Compliance',
            href: edit(),
        },
    ],
};
