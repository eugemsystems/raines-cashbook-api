import { Head } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/maintenance';
import { Spinner } from '@tailux/components/ui';

export default function MaintenanceSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Maintenance settings" />

            <SettingsSection
                title="Maintenance"
                description="The message, ETA and bypass secret used the next time maintenance mode is turned on from the Maintenance admin page. Flipping the live switch itself happens there, not here."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Maintenance page"
                        description="A blank message falls back to a generic one. The bypass secret lets staff reach the app at /<secret> while it's down."
                        icon={Wrench}
                        tone="orange"
                        fields={pickFields(settings.maintenance, ['maintenance.message', 'maintenance.eta', 'maintenance.bypass_secret'])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

MaintenanceSettings.layout = {
    breadcrumbs: [
        {
            title: 'Maintenance',
            href: edit(),
        },
    ],
};
