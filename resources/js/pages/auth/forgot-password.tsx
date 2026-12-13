import { Head } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { api, ApiError } from '@/lib/api';
import { login } from '@/routes';
import { Button, Input } from '@tailux/components/ui';

export default function ForgotPassword() {
    const [email, setEmail] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const [status, setStatus] = useState<string>();

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setError(undefined);

        try {
            const response = await api.post<{ message: string }>(
                '/auth/forgot-password',
                { email },
            );
            setStatus(response.message);
        } catch (err) {
            if (err instanceof ApiError) {
                setError(err.fieldError('email'));
            }
        } finally {
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Forgot password" />

            {status && (
                <p className="text-success mb-4 text-center text-sm font-medium">
                    {status}
                </p>
            )}

            <form onSubmit={handleSubmit} autoComplete="off">
                <Input
                    label="Email address"
                    placeholder="Enter your email"
                    type="email"
                    name="email"
                    autoComplete="off"
                    autoFocus
                    prefix={<Mail className="size-5" strokeWidth={1.5} />}
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    error={error}
                />

                <Button
                    type="submit"
                    className="mt-5 w-full"
                    color="primary"
                    disabled={processing}
                    data-test="email-password-reset-link-button"
                >
                    Email password reset link
                </Button>
            </form>

            <div className="text-xs-plus mt-4 text-center">
                <p className="line-clamp-1">
                    <span>Or, return to</span>{' '}
                    <a
                        className="text-primary-600 hover:text-primary-800 dark:text-primary-400 dark:hover:text-primary-600 transition-colors"
                        href={login().url}
                    >
                        log in
                    </a>
                </p>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Forgot Password',
    description: 'Enter your email to receive a password reset link',
};
