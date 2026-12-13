import { Head } from '@inertiajs/react';
import { Image } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/media';
import { Spinner } from '@tailux/components/ui';

export default function MediaSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Media Library settings" />

            <SettingsSection
                title="Media Library"
                description="Where uploaded files are stored, how large they may be, and which file types are accepted."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Storage & limits"
                        description="Applies to every future upload — files already stored keep their existing disk."
                        icon={Image}
                        tone="pink"
                        fields={pickFields(settings.media, ['media.disk', 'media.max_file_size_kb', 'media.allowed_mime_types'])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

MediaSettings.layout = {
    breadcrumbs: [
        {
            title: 'Media Library',
            href: edit(),
        },
    ],
};
