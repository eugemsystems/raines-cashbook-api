import { Head, router } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import TailuxPasskeyVerify from '@/components/tailux/passkey-verify';
import TailuxPasswordInput from '@/components/tailux/password-input';
import { api, ApiError } from '@/lib/api';
import { Button } from '@tailux/components/ui';

export default function ConfirmPassword() {
    const [password, setPassword] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setError(undefined);

        try {
            const response = await api.post<{ redirect?: string }>(
                '/auth/confirm-password',
                { password },
            );
            router.visit(response?.redirect ?? '/dashboard');
        } catch (err) {
            if (err instanceof ApiError) {
                setError(err.fieldError('password'));
            }

            setPassword('');
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Confirm password" />

            <TailuxPasskeyVerify
                routes={{
                    options: '/api/v1/auth/passkeys/confirm/options',
                    submit: '/api/v1/auth/passkeys/confirm',
                }}
                label="Confirm with passkey"
                loadingLabel="Confirming..."
                separator="Or confirm with password"
            />

            <form onSubmit={handleSubmit} autoComplete="off">
                <TailuxPasswordInput
                    label="Password"
                    placeholder="Enter your password"
                    name="password"
                    autoComplete="current-password"
                    autoFocus
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    error={error}
                />

                <Button
                    type="submit"
                    className="mt-5 w-full"
                    color="primary"
                    disabled={processing}
                    data-test="confirm-password-button"
                >
                    Confirm password
                </Button>
            </form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm Password',
    description:
        'This is a secure area of the application. Please confirm your password before continuing.',
};
