import { Head } from '@inertiajs/react';
import { HeartPulse } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/health';
import { Spinner } from '@tailux/components/ui';

export default function HealthSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="System Health settings" />

            <SettingsSection
                title="System Health"
                description="Choose which checks run and whether the JSON endpoint is reachable without signing in."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Checks & endpoint"
                        description="The database, cache, queue and disk-space checks run once a minute. External uptime monitors typically can't authenticate, so the endpoint is public by default."
                        icon={HeartPulse}
                        tone="teal"
                        fields={pickFields(settings.health, ['health.checks', 'health.public_endpoint'])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

HealthSettings.layout = {
    breadcrumbs: [
        {
            title: 'System Health',
            href: edit(),
        },
    ],
};
