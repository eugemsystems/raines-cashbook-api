import { Head } from '@inertiajs/react';
import { Mail, MessageCircle, Send, Slack, Smartphone } from 'lucide-react';
import SettingsSection, { SettingsDivider } from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { TestChannel } from '@/components/system-settings/test-channel';
import { edit } from '@/routes/communications';
import { Spinner } from '@tailux/components/ui';

export default function Communications() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Communications settings" />

            <SettingsSection
                title="Communications"
                description="Every security notification always goes to the recipient's in-app notifications (Laravel's own notifications table — always on, not configurable). Everything below is an additional relay, sent alongside it once enabled and fully configured."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <SettingsGroupForm
                            title="Email"
                            description="On by default."
                            icon={Mail}
                            tone="primary"
                            fields={pickFields(settings.communications, ['communications.email_enabled'])}
                            onSaved={refetch}
                        />
                        <TestChannel channel="email" label="Email" withRecipient />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="Slack"
                            description="Posts to a single incoming webhook — not per-user delivery, useful as an ops/security channel."
                            icon={Slack}
                            tone="purple"
                            fields={pickFields(settings.communications, [
                                'communications.slack_enabled',
                                'communications.slack_webhook_url',
                            ])}
                            onSaved={refetch}
                        />
                        <TestChannel channel="slack" label="Slack" />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="SMS"
                            description="Via Twilio's REST API, relayed to a single configured number (e.g. an on-call phone)."
                            icon={Smartphone}
                            tone="orange"
                            fields={pickFields(settings.communications, [
                                'communications.sms_enabled',
                                'communications.sms_account_sid',
                                'communications.sms_auth_token',
                                'communications.sms_from_number',
                                'communications.sms_to_number',
                            ])}
                            onSaved={refetch}
                        />
                        <TestChannel channel="sms" label="SMS" />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="WhatsApp"
                            description="Via Twilio's WhatsApp Business API — reuses the same Account SID/Auth Token as SMS above."
                            icon={MessageCircle}
                            tone="success"
                            fields={pickFields(settings.communications, [
                                'communications.whatsapp_enabled',
                                'communications.whatsapp_from_number',
                                'communications.whatsapp_to_number',
                            ])}
                            onSaved={refetch}
                        />
                        <TestChannel channel="whatsapp" label="WhatsApp" />

                        <SettingsDivider />

                        <SettingsGroupForm
                            title="Telegram"
                            description="Posts to a single chat via a Telegram bot."
                            icon={Send}
                            tone="info"
                            fields={pickFields(settings.communications, [
                                'communications.telegram_enabled',
                                'communications.telegram_bot_token',
                                'communications.telegram_chat_id',
                            ])}
                            onSaved={refetch}
                        />
                        <TestChannel channel="telegram" label="Telegram" />
                    </>
                )}
            </SettingsSection>
        </>
    );
}

Communications.layout = {
    breadcrumbs: [
        {
            title: 'Communications',
            href: edit(),
        },
    ],
};
