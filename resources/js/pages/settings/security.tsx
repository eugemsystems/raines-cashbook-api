import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import SettingsSection, {
    SettingsDivider,
    SettingsSubsection,
} from '@/components/settings-section';
import TailuxPasswordInput from '@/components/tailux/password-input';
import { edit } from '@/routes/security';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import ManageSessions from '@/components/manage-sessions';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import { Button } from '@tailux/components/ui';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Security settings" />

            <SettingsSection
                title="Security"
                description="Update your password, two-factor authentication, and active sessions."
            >
                <SettingsSubsection
                    title="Password Reset"
                    description="Update your password here. Enter your current and new password."
                >
                    <Form
                        {...SecurityController.update.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="mt-8 space-y-6">
                                    <div className="grid grid-cols-1 md:grid-cols-3">
                                        <p className="my-auto font-medium">
                                            Current Password:
                                        </p>
                                        <div className="mt-1.5 flex-1 md:col-span-2 md:mt-0">
                                            <TailuxPasswordInput
                                                ref={currentPasswordInput}
                                                name="current_password"
                                                autoComplete="current-password"
                                                placeholder="********"
                                                error={
                                                    errors.current_password
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-1 md:grid-cols-3">
                                        <p className="my-auto font-medium">
                                            New Password:
                                        </p>
                                        <div className="mt-1.5 flex-1 md:col-span-2 md:mt-0">
                                            <TailuxPasswordInput
                                                ref={passwordInput}
                                                name="password"
                                                autoComplete="new-password"
                                                placeholder="********"
                                                passwordrules={
                                                    props.passwordRules
                                                }
                                                error={errors.password}
                                            />
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-1 md:grid-cols-3">
                                        <p className="my-auto font-medium">
                                            Confirm Password:
                                        </p>
                                        <div className="mt-1.5 flex-1 md:col-span-2 md:mt-0">
                                            <TailuxPasswordInput
                                                name="password_confirmation"
                                                autoComplete="new-password"
                                                placeholder="********"
                                                passwordrules={
                                                    props.passwordRules
                                                }
                                            />
                                            <InputError
                                                className="mt-1"
                                                message={
                                                    errors.password_confirmation
                                                }
                                            />
                                        </div>
                                    </div>
                                </div>
                                <div className="mt-4 text-end">
                                    <Button
                                        type="submit"
                                        color="primary"
                                        disabled={processing}
                                        data-test="update-password-button"
                                    >
                                        Update password
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </SettingsSubsection>

                <SettingsDivider />

                <ManageTwoFactor
                    canManageTwoFactor={props.canManageTwoFactor}
                    requiresConfirmation={props.requiresConfirmation}
                    twoFactorEnabled={props.twoFactorEnabled}
                />

                <SettingsDivider />

                <ManagePasskeys
                    canManagePasskeys={props.canManagePasskeys}
                    passkeys={props.passkeys}
                />

                <SettingsDivider />

                <ManageSessions />
            </SettingsSection>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: edit(),
        },
    ],
};
