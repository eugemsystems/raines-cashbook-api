import { Head } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { TestChannel } from '@/components/system-settings/test-channel';
import { edit } from '@/routes/mail';
import { Spinner } from '@tailux/components/ui';

export default function Mail() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Mail settings" />

            <SettingsSection
                title="Mail"
                description="SMTP server used to send outgoing email."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <SettingsGroupForm
                            title="SMTP"
                            description="Used for every outgoing email — verification, password resets, security alerts. Anything left blank falls back to the value in the server's .env file."
                            fields={settings.mail}
                            onSaved={refetch}
                        />
                        <TestChannel channel="email" label="Email" withRecipient />
                    </>
                )}
            </SettingsSection>
        </>
    );
}

Mail.layout = {
    breadcrumbs: [
        {
            title: 'Mail',
            href: edit(),
        },
    ],
};
