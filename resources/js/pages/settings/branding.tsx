import { Head } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { ImageUploadSetting, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/branding';
import { Spinner } from '@tailux/components/ui';

export default function Branding() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Branding settings" />

            <SettingsSection
                title="Branding"
                description="Shown on the sign-in page and throughout the app."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <div className="space-y-4">
                        <ImageUploadSetting
                            label="Logo"
                            field={settings.branding?.['branding.logo_path']}
                            uploadPath="/settings/system/logo"
                            deletePath="/settings/system/logo"
                            formFieldName="logo"
                            onChange={refetch}
                        />
                        <ImageUploadSetting
                            label="Logo (dark mode)"
                            field={settings.branding?.['branding.logo_dark_path']}
                            uploadPath="/settings/system/logo-dark"
                            deletePath="/settings/system/logo-dark"
                            formFieldName="logo"
                            onChange={refetch}
                        />
                        <ImageUploadSetting
                            label="Favicon"
                            field={settings.branding?.['branding.favicon_path']}
                            uploadPath="/settings/system/favicon"
                            deletePath="/settings/system/favicon"
                            formFieldName="favicon"
                            accept="image/*,.ico"
                            onChange={refetch}
                        />
                    </div>
                )}
            </SettingsSection>
        </>
    );
}

Branding.layout = {
    breadcrumbs: [
        {
            title: 'Branding',
            href: edit(),
        },
    ],
};
