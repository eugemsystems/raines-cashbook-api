import { Head } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/security-policy';
import { Spinner } from '@tailux/components/ui';

export default function SecurityPolicy() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Security policy settings" />

            <SettingsSection
                title="Security Policy"
                description="Application-wide security requirements — not to be confused with your own Security settings, which only affect your own account."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Enforcement"
                        description="Require two-factor authentication before a user can do anything else, and cap how many devices can be signed in at once."
                        fields={settings.security}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

SecurityPolicy.layout = {
    breadcrumbs: [
        {
            title: 'Security Policy',
            href: edit(),
        },
    ],
};
