import { Head, router, setLayoutProps } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';
import { api, ApiError } from '@/lib/api';
import { dashboard } from '@/routes';
import { Button, Input } from '@tailux/components/ui';

export default function TwoFactorChallenge() {
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');
    const [recoveryCode, setRecoveryCode] = useState<string>('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{
        code?: string;
        recovery_code?: string;
    }>({});

    const authConfigContent = useMemo<{
        title: string;
        description: string;
        toggleText: string;
    }>(() => {
        if (showRecoveryInput) {
            return {
                title: 'Recovery Code',
                description:
                    'Please confirm access to your account by entering one of your emergency recovery codes.',
                toggleText: 'login using an authentication code',
            };
        }

        return {
            title: 'Authentication Code',
            description:
                'Enter the authentication code provided by your authenticator application.',
            toggleText: 'login using a recovery code',
        };
    }, [showRecoveryInput]);

    setLayoutProps({
        title: authConfigContent.title,
        description: authConfigContent.description,
    });

    const toggleRecoveryMode = (): void => {
        setShowRecoveryInput(!showRecoveryInput);
        setErrors({});
        setCode('');
        setRecoveryCode('');
    };

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            await api.post('/auth/two-factor-challenge', {
                code: showRecoveryInput ? undefined : code,
                recovery_code: showRecoveryInput ? recoveryCode : undefined,
            });

            router.visit(dashboard().url);
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors({
                    code: error.fieldError('code'),
                    recovery_code: error.fieldError('recovery_code'),
                });
            }

            setCode('');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Two-factor authentication" />

            <form onSubmit={handleSubmit} autoComplete="off">
                {showRecoveryInput ? (
                    <Input
                        label="Recovery code"
                        name="recovery_code"
                        type="text"
                        placeholder="Enter recovery code"
                        autoFocus={showRecoveryInput}
                        required
                        prefix={
                            <KeyRound className="size-5" strokeWidth={1.5} />
                        }
                        value={recoveryCode}
                        onChange={(e) => setRecoveryCode(e.target.value)}
                        error={errors.recovery_code}
                    />
                ) : (
                    <Input
                        label="Authentication code"
                        name="code"
                        type="text"
                        inputMode="numeric"
                        placeholder="123456"
                        maxLength={6}
                        autoFocus
                        required
                        className="text-center tracking-[0.5em]"
                        prefix={
                            <KeyRound className="size-5" strokeWidth={1.5} />
                        }
                        value={code}
                        onChange={(e) =>
                            setCode(e.target.value.replace(/\D/g, ''))
                        }
                        error={errors.code}
                    />
                )}

                <Button
                    type="submit"
                    className="mt-5 w-full"
                    color="primary"
                    disabled={processing}
                >
                    Continue
                </Button>

                <p className="text-xs-plus dark:text-dark-300 mt-4 text-center text-gray-400">
                    <span>or you can </span>
                    <button
                        type="button"
                        className="text-primary-600 hover:text-primary-800 dark:text-primary-400 dark:hover:text-primary-600 underline transition-colors"
                        onClick={toggleRecoveryMode}
                    >
                        {authConfigContent.toggleText}
                    </button>
                </p>
            </form>
        </>
    );
}
