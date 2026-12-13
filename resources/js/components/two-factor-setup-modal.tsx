import { Check, Copy, KeyRound, ScanLine } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import AlertError from '@/components/alert-error';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { api, ApiError } from '@/lib/api';
import { Button, Checkbox, Input, Spinner } from '@tailux/components/ui';

function GridScanIcon() {
    return (
        <div className="dark:border-dark-500 dark:bg-dark-700 mb-3 rounded-full border border-gray-200 bg-white p-0.5 shadow-sm">
            <div className="dark:border-dark-500 dark:bg-dark-600 relative overflow-hidden rounded-full border border-gray-200 bg-gray-100 p-2.5">
                <div className="absolute inset-0 grid grid-cols-5 opacity-50">
                    {Array.from({ length: 5 }, (_, i) => (
                        <div
                            key={`col-${i + 1}`}
                            className="dark:border-dark-500 border-r border-gray-200 last:border-r-0"
                        />
                    ))}
                </div>
                <div className="absolute inset-0 grid grid-rows-5 opacity-50">
                    {Array.from({ length: 5 }, (_, i) => (
                        <div
                            key={`row-${i + 1}`}
                            className="dark:border-dark-500 border-b border-gray-200 last:border-b-0"
                        />
                    ))}
                </div>
                <ScanLine className="dark:text-dark-100 relative z-20 size-6 text-gray-800" />
            </div>
        </div>
    );
}

function TwoFactorSetupStep({
    qrCodeSvg,
    manualSetupKey,
    buttonText,
    onNextStep,
    errors,
}: {
    qrCodeSvg: string | null;
    manualSetupKey: string | null;
    buttonText: string;
    onNextStep: () => void;
    errors: string[];
}) {
    const [copiedText, copy] = useClipboard();
    const IconComponent = copiedText === manualSetupKey ? Check : Copy;

    return (
        <>
            {errors?.length ? (
                <AlertError errors={errors} />
            ) : (
                <>
                    <div className="mx-auto flex max-w-md overflow-hidden">
                        <div className="dark:border-dark-500 mx-auto aspect-square w-64 rounded-lg border border-gray-200">
                            <div className="z-10 flex h-full w-full items-center justify-center p-5">
                                {qrCodeSvg ? (
                                    // Always a plain white square behind the QR code, in both
                                    // themes — a scanner needs real light-on-dark contrast, and
                                    // inverting the colours for dark mode (as this used to do)
                                    // silently produced a negative QR code that most scanners
                                    // can't read at all.
                                    <div
                                        className="aspect-square w-full rounded-lg bg-white p-2 [&_svg]:size-full"
                                        dangerouslySetInnerHTML={{
                                            __html: qrCodeSvg,
                                        }}
                                    />
                                ) : (
                                    <Spinner />
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex w-full space-x-5">
                        <Button
                            color="primary"
                            className="w-full"
                            onClick={onNextStep}
                        >
                            {buttonText}
                        </Button>
                    </div>

                    <div className="relative flex w-full items-center justify-center">
                        <div className="dark:bg-dark-500 absolute inset-0 top-1/2 h-px w-full bg-gray-200" />
                        <span className="dark:bg-dark-700 dark:text-dark-300 relative bg-white px-2 py-1 text-gray-500">
                            or, enter the code manually
                        </span>
                    </div>

                    <div className="flex w-full space-x-2">
                        <div className="dark:border-dark-500 flex w-full items-stretch overflow-hidden rounded-xl border border-gray-200">
                            {!manualSetupKey ? (
                                <div className="dark:bg-dark-600 flex h-full w-full items-center justify-center bg-gray-100 p-3">
                                    <Spinner />
                                </div>
                            ) : (
                                <>
                                    <input
                                        type="text"
                                        readOnly
                                        value={manualSetupKey}
                                        className="dark:text-dark-100 h-full w-full p-3 text-gray-800 outline-none"
                                    />
                                    <button
                                        onClick={() => copy(manualSetupKey)}
                                        className="dark:border-dark-500 dark:hover:bg-dark-600 border-l border-gray-200 px-3 hover:bg-gray-100"
                                    >
                                        <IconComponent className="w-4" />
                                    </button>
                                </>
                            )}
                        </div>
                    </div>
                </>
            )}
        </>
    );
}

function TwoFactorVerificationStep({
    onBack,
    onConfirmed,
    onVerified,
}: {
    onBack: () => void;
    onConfirmed: () => void;
    onVerified: () => void;
}) {
    const [code, setCode] = useState<string>('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const pinInputContainerRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setTimeout(() => {
            pinInputContainerRef.current?.querySelector('input')?.focus();
        }, 0);
    }, []);

    async function handleSubmit() {
        setProcessing(true);
        setError(undefined);

        try {
            await api.post('/auth/two-factor/confirm', { code });
            onConfirmed();
            // Don't close yet — the recovery-codes step is the whole point:
            // this is the one moment we know the user can still see them.
            onVerified();
        } catch (err) {
            if (err instanceof ApiError) {
                setError(err.fieldError('code'));
            }

            setCode('');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <div ref={pinInputContainerRef} className="relative w-full space-y-3">
            <div className="flex w-full flex-col items-center space-y-3 py-2">
                <Input
                    id="otp"
                    name="code"
                    type="text"
                    inputMode="numeric"
                    maxLength={OTP_MAX_LENGTH}
                    value={code}
                    onChange={(e) => setCode(e.target.value.replace(/\D/g, ''))}
                    disabled={processing}
                    autoFocus
                    className="text-center tracking-[0.5em]"
                    error={error}
                />
            </div>

            <div className="flex w-full space-x-5">
                <Button
                    type="button"
                    variant="outlined"
                    className="flex-1"
                    onClick={onBack}
                    disabled={processing}
                >
                    Back
                </Button>
                <Button
                    type="button"
                    color="primary"
                    className="flex-1"
                    onClick={handleSubmit}
                    disabled={processing || code.length < OTP_MAX_LENGTH}
                >
                    Confirm
                </Button>
            </div>
        </div>
    );
}

/**
 * Shown exactly once, right after 2FA is confirmed — the only point we can
 * be sure the person is looking, since from here on recovering the account
 * without these codes means asking an admin (or, if they *are* the only
 * admin, server/CLI access). Closing is deliberately gated on an explicit
 * "I've saved these" acknowledgement rather than just a close button.
 */
function TwoFactorRecoveryCodesStep({
    recoveryCodesList,
    fetchRecoveryCodes,
    onDone,
}: {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    onDone: () => void;
}) {
    const [loading, setLoading] = useState(recoveryCodesList.length === 0);
    const [saved, setSaved] = useState(false);
    const [copiedText, copy] = useClipboard();
    const joinedCodes = recoveryCodesList.join('\n');

    useEffect(() => {
        if (recoveryCodesList.length === 0) {
            void fetchRecoveryCodes().finally(() => setLoading(false));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <div className="w-full space-y-4">
            {loading ? (
                <div className="flex justify-center py-6">
                    <Spinner />
                </div>
            ) : (
                <div
                    className="dark:bg-dark-600 grid gap-1 rounded-lg bg-gray-100 p-4 font-mono text-sm"
                    role="list"
                    aria-label="Recovery codes"
                >
                    {recoveryCodesList.map((code) => (
                        <div key={code} role="listitem" className="select-text">
                            {code}
                        </div>
                    ))}
                </div>
            )}

            <Button
                type="button"
                variant="outlined"
                className="w-full gap-2"
                disabled={loading}
                onClick={() => copy(joinedCodes)}
            >
                {copiedText === joinedCodes ? <Check className="size-4" /> : <Copy className="size-4" />}
                Copy all codes
            </Button>

            <Checkbox
                label="I've saved these recovery codes somewhere safe."
                checked={saved}
                onChange={(e) => setSaved(e.target.checked)}
            />

            <Button
                type="button"
                color="primary"
                className="w-full"
                disabled={!saved}
                onClick={onDone}
            >
                Done
            </Button>
        </div>
    );
}

type Step = 'setup' | 'verify' | 'recovery-codes';

type Props = {
    isOpen: boolean;
    onClose: () => void;
    requiresConfirmation: boolean;
    twoFactorEnabled: boolean;
    qrCodeSvg: string | null;
    manualSetupKey: string | null;
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    clearSetupData: () => void;
    fetchSetupData: () => Promise<void>;
    errors: string[];
    onConfirmed: () => void;
};

export default function TwoFactorSetupModal({
    isOpen,
    onClose,
    requiresConfirmation,
    twoFactorEnabled,
    qrCodeSvg,
    manualSetupKey,
    recoveryCodesList,
    fetchRecoveryCodes,
    clearSetupData,
    fetchSetupData,
    errors,
    onConfirmed,
}: Props) {
    const [step, setStep] = useState<Step>('setup');

    const modalConfig = useMemo<{
        title: string;
        description: string;
        buttonText: string;
    }>(() => {
        if (step === 'recovery-codes') {
            return {
                title: 'Save your recovery codes',
                description:
                    "These are the only way back into your account if you ever lose access to your authenticator app. Each code works once — store them somewhere safe, like a password manager.",
                buttonText: 'Done',
            };
        }

        if (step === 'verify') {
            return {
                title: 'Verify authentication code',
                description:
                    'Enter the 6-digit code from your authenticator app',
                buttonText: 'Continue',
            };
        }

        return {
            title: 'Enable two-factor authentication',
            description:
                'To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app',
            buttonText: 'Continue',
        };
    }, [step]);

    const resetModalState = useCallback(() => {
        if (twoFactorEnabled) {
            clearSetupData();
        }

        setStep('setup');
    }, [clearSetupData, twoFactorEnabled]);

    const handleClose = useCallback(() => {
        resetModalState();
        onClose();
    }, [onClose, resetModalState]);

    const handleModalNextStep = useCallback(() => {
        if (requiresConfirmation) {
            setStep('verify');

            return;
        }

        clearSetupData();
        handleClose();
    }, [requiresConfirmation, clearSetupData, handleClose]);

    const fetchSetupDataRef = useRef(fetchSetupData);

    useEffect(() => {
        fetchSetupDataRef.current = fetchSetupData;
    }, [fetchSetupData]);

    useEffect(() => {
        if (isOpen && !qrCodeSvg) {
            void fetchSetupDataRef.current();
        }
    }, [isOpen, qrCodeSvg]);

    return (
        <Dialog open={isOpen} onOpenChange={(open) => !open && step !== 'recovery-codes' && handleClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader className="flex items-center justify-center">
                    {step === 'recovery-codes' ? (
                        <KeyRound className="dark:text-dark-100 mb-3 size-10 text-gray-800" />
                    ) : (
                        <GridScanIcon />
                    )}
                    <DialogTitle>{modalConfig.title}</DialogTitle>
                    <DialogDescription className="text-center">
                        {modalConfig.description}
                    </DialogDescription>
                </DialogHeader>

                <div className="flex flex-col items-center space-y-5">
                    {step === 'verify' && (
                        <TwoFactorVerificationStep
                            onBack={() => setStep('setup')}
                            onConfirmed={onConfirmed}
                            onVerified={() => setStep('recovery-codes')}
                        />
                    )}
                    {step === 'setup' && (
                        <TwoFactorSetupStep
                            qrCodeSvg={qrCodeSvg}
                            manualSetupKey={manualSetupKey}
                            buttonText={modalConfig.buttonText}
                            onNextStep={handleModalNextStep}
                            errors={errors}
                        />
                    )}
                    {step === 'recovery-codes' && (
                        <TwoFactorRecoveryCodesStep
                            recoveryCodesList={recoveryCodesList}
                            fetchRecoveryCodes={fetchRecoveryCodes}
                            onDone={handleClose}
                        />
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
