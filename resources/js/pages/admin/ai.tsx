import { Head } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/admin/ai';
import { AiKeys } from '@/components/admin/ai-keys';
import { Spinner } from '@tailux/components/ui';

export default function AiSettings() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="AI settings" />

            <SettingsSection title="AI" description="Keys for the AI features. Leave a secret field blank to keep the saved value.">
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <div className="space-y-6">
                    <AiKeys />
                    <SettingsGroupForm
                        title="AI providers"
                        description="A free Google Gemini key (aistudio.google.com) is enough for Ask AI and for reading pasted records. You can put several keys in a field, separated by commas, or add them in the list above. If an Anthropic key is also saved, Ask AI uses that instead. On the free Gemini tier, what is sent (including business figures) may be used by Google to improve its products."
                        icon={Bot}
                        tone="primary"
                        fields={pickFields(settings.coach, ['coach.gemini_api_key', 'coach.api_key', 'coach.model'])}
                        onSaved={refetch}
                    />
                    </div>
                )}
            </SettingsSection>
        </>
    );
}

AiSettings.layout = {
    breadcrumbs: [
        {
            title: 'AI',
            href: edit(),
        },
    ],
};
