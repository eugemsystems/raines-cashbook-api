import { Head } from '@inertiajs/react';
import { DatabaseBackup } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/backups';
import { Spinner } from '@tailux/components/ui';

export default function BackupsSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Backups settings" />

            <SettingsSection
                title="Backups"
                description="Where backups are stored, how often they run, how long they're kept, and whether a failure gets relayed to the configured Communications channels."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Schedule & retention"
                        description="Changing the disk or schedule takes effect from the next scheduled run onward."
                        icon={DatabaseBackup}
                        tone="cyan"
                        fields={pickFields(settings.backups, [
                            'backups.disk',
                            'backups.schedule',
                            'backups.retention_days',
                            'backups.notify_on_failure',
                        ])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

BackupsSettings.layout = {
    breadcrumbs: [
        {
            title: 'Backups',
            href: edit(),
        },
    ],
};
