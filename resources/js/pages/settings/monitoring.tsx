import { Head } from '@inertiajs/react';
import { Activity, Bug } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/monitoring';
import { Spinner } from '@tailux/components/ui';

export default function MonitoringSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Monitoring settings" />

            <SettingsSection
                title="Monitoring"
                description="Two independent switches: Pulse for performance dashboards, and error tracking (Sentry or Flare) for full stack traces and alerting."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <div className="space-y-8">
                        <SettingsGroupForm
                            title="Pulse"
                            description="Slow requests, slow queries, exceptions and job throughput."
                            icon={Activity}
                            tone="primary"
                            fields={pickFields(settings.monitoring, ['monitoring.pulse_enabled'])}
                            onSaved={refetch}
                        />
                        <SettingsGroupForm
                            title="Error tracking"
                            description="Pick a provider and paste its DSN or API key. Leave a secret field blank to keep the saved value."
                            icon={Bug}
                            tone="danger"
                            fields={pickFields(settings.monitoring, [
                                'monitoring.error_tracking_enabled',
                                'monitoring.error_tracking_provider',
                                'monitoring.sentry_dsn',
                                'monitoring.flare_key',
                            ])}
                            onSaved={refetch}
                        />
                    </div>
                )}
            </SettingsSection>
        </>
    );
}

MonitoringSettings.layout = {
    breadcrumbs: [
        {
            title: 'Monitoring',
            href: edit(),
        },
    ],
};
