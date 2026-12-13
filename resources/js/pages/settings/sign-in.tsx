import { Head } from '@inertiajs/react';
import SettingsSection, { SettingsDivider } from '@/components/settings-section';
import { SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/sign-in';
import { Spinner } from '@tailux/components/ui';

export default function SignIn() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Sign-in settings" />

            <SettingsSection
                title="Sign-in & Bot Protection"
                description="Social login providers and reCAPTCHA."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <SettingsGroupForm
                            title="Google sign-in"
                            description="OAuth credentials for Sign in with Google."
                            fields={settings.google}
                            onSaved={refetch}
                        />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="GitHub sign-in"
                            description="OAuth credentials for Sign in with GitHub."
                            fields={settings.github}
                            onSaved={refetch}
                        />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="reCAPTCHA"
                            description="Google reCAPTCHA keys for bot protection on login and register."
                            fields={settings.recaptcha}
                            onSaved={refetch}
                        />
                    </>
                )}
            </SettingsSection>
        </>
    );
}

SignIn.layout = {
    breadcrumbs: [
        {
            title: 'Sign-in & Bot Protection',
            href: edit(),
        },
    ],
};
