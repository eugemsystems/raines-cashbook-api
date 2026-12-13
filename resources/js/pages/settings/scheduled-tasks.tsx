import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/scheduled-tasks';
import { Spinner } from '@tailux/components/ui';

export default function ScheduledTasksSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Scheduled Tasks settings" />

            <SettingsSection
                title="Scheduled Tasks"
                description="Whether an overdue monitored task relays an alert to the configured Communications channels."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Missed-task alerts"
                        description="Checked every five minutes. A task counts as overdue once it's later than its cron schedule plus its grace period."
                        icon={CalendarClock}
                        tone="purple"
                        fields={pickFields(settings['schedule-monitoring'], ['schedule-monitoring.notify_on_overdue'])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

ScheduledTasksSettings.layout = {
    breadcrumbs: [
        {
            title: 'Scheduled Tasks',
            href: edit(),
        },
    ],
};
