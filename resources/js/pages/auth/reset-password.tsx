import { Head, router } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { FormEvent, useState } from 'react';
import TailuxPasswordInput from '@/components/tailux/password-input';
import { api, ApiError } from '@/lib/api';
import { login } from '@/routes';
import { Button, Input } from '@tailux/components/ui';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const [password, setPassword] = useState('');
    const [passwordConfirmation, setPasswordConfirmation] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            await api.post(
                '/auth/reset-password',
                {
                    token,
                    email,
                    password,
                    password_confirmation: passwordConfirmation,
                },
                { successMessage: 'Your password has been reset — sign in with your new password.' },
            );

            router.visit(login().url);
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors({
                    email: error.fieldError('email') ?? '',
                    password: error.fieldError('password') ?? '',
                });
            }

            setPassword('');
            setPasswordConfirmation('');
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Reset password" />

            <form onSubmit={handleSubmit} autoComplete="off">
                <div className="space-y-4">
                    <Input
                        label="Email"
                        type="email"
                        name="email"
                        autoComplete="email"
                        prefix={<Mail className="size-5" strokeWidth={1.5} />}
                        value={email}
                        readOnly
                        error={errors.email}
                    />

                    <TailuxPasswordInput
                        label="Password"
                        placeholder="Enter your new password"
                        name="password"
                        autoComplete="new-password"
                        autoFocus
                        passwordrules={passwordRules}
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        error={errors.password}
                    />

                    <TailuxPasswordInput
                        label="Confirm password"
                        placeholder="Repeat your new password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        value={passwordConfirmation}
                        onChange={(e) =>
                            setPasswordConfirmation(e.target.value)
                        }
                    />
                </div>

                <Button
                    type="submit"
                    className="mt-5 w-full"
                    color="primary"
                    disabled={processing}
                    data-test="reset-password-button"
                >
                    Reset password
                </Button>
            </form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset Password',
    description: 'Please enter your new password below',
};
