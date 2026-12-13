import { ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { SettingsSubsection } from '@/components/settings-section';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { api } from '@/lib/api';
import { Button } from '@tailux/components/ui';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

export default function ManageTwoFactor(props: Props) {
    const requiresConfirmation = props.requiresConfirmation ?? false;
    const [twoFactorEnabled, setTwoFactorEnabled] = useState(
        props.twoFactorEnabled ?? false,
    );

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);
    const [enabling, setEnabling] = useState(false);
    const [disabling, setDisabling] = useState(false);
    const prevTwoFactorEnabled = useRef(twoFactorEnabled);

    useEffect(() => {
        if (prevTwoFactorEnabled.current && !twoFactorEnabled) {
            clearTwoFactorAuthData();
        }

        prevTwoFactorEnabled.current = twoFactorEnabled;
    }, [twoFactorEnabled, clearTwoFactorAuthData]);

    async function handleEnable() {
        setEnabling(true);

        try {
            await api.post('/auth/two-factor');
            setShowSetupModal(true);
        } finally {
            setEnabling(false);
        }
    }

    async function handleDisable() {
        setDisabling(true);

        try {
            await api.delete('/auth/two-factor');
            setTwoFactorEnabled(false);
        } finally {
            setDisabling(false);
        }
    }

    if (!(props.canManageTwoFactor ?? false)) {
        return null;
    }

    return (
        <SettingsSubsection
            title="Two-Factor Authentication"
            description="Manage your two-factor authentication settings."
        >
            {twoFactorEnabled ? (
                <div className="mt-4 flex flex-col items-start justify-start space-y-4">
                    <p className="dark:text-dark-300 text-sm text-gray-500">
                        You will be prompted for a secure, random pin during
                        login, which you can retrieve from the TOTP-supported
                        application on your phone.
                    </p>

                    <div className="relative inline">
                        <Button
                            color="error"
                            disabled={disabling}
                            onClick={handleDisable}
                        >
                            Disable 2FA
                        </Button>
                    </div>

                    <TwoFactorRecoveryCodes
                        recoveryCodesList={recoveryCodesList}
                        fetchRecoveryCodes={fetchRecoveryCodes}
                        errors={errors}
                    />
                </div>
            ) : (
                <div className="mt-4 flex flex-col items-start justify-start space-y-4">
                    <p className="dark:text-dark-300 text-sm text-gray-500">
                        When you enable two-factor authentication, you will be
                        prompted for a secure pin during login. This pin can be
                        retrieved from a TOTP-supported application on your
                        phone.
                    </p>

                    <div>
                        {hasSetupData ? (
                            <Button
                                color="primary"
                                className="gap-2"
                                onClick={() => setShowSetupModal(true)}
                            >
                                <ShieldCheck className="size-4" />
                                Continue setup
                            </Button>
                        ) : (
                            <Button
                                color="primary"
                                disabled={enabling}
                                onClick={handleEnable}
                            >
                                Enable 2FA
                            </Button>
                        )}
                    </div>
                </div>
            )}

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                requiresConfirmation={requiresConfirmation}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                recoveryCodesList={recoveryCodesList}
                fetchRecoveryCodes={fetchRecoveryCodes}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
                onConfirmed={() => setTwoFactorEnabled(true)}
            />
        </SettingsSubsection>
    );
}
