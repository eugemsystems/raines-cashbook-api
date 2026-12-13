import { Head, router, usePage } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { FormEvent, useState } from 'react';
import Recaptcha from '@/components/recaptcha';
import SocialLoginButtons from '@/components/social-login-buttons';
import TailuxPasskeyVerify from '@/components/tailux/passkey-verify';
import TailuxPasswordInput from '@/components/tailux/password-input';
import { api, ApiError } from '@/lib/api';
import { dashboard } from '@/routes';
import { request } from '@/routes/password';
import { Button, Checkbox, Input } from '@tailux/components/ui';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

type LoginResponse = {
    data?: { id: number };
    token?: string;
    two_factor?: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    const { recaptchaSiteKey } = usePage().props;
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [remember, setRemember] = useState(false);
    const [recaptchaToken, setRecaptchaToken] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [magicLinkSending, setMagicLinkSending] = useState(false);
    const [magicLinkSent, setMagicLinkSent] = useState(false);

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const response = await api.post<LoginResponse>('/auth/login', {
                email,
                password,
                remember,
                recaptcha_token: recaptchaToken,
            });

            if (response.two_factor) {
                router.visit('/two-factor-challenge');
                return;
            }

            router.visit(dashboard().url);
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors({
                    email: error.fieldError('email') ?? '',
                    password: error.fieldError('password') ?? '',
                    recaptcha_token: error.fieldError('recaptcha_token') ?? '',
                });
            }

            setProcessing(false);
        }
    }

    async function handleMagicLink() {
        if (!email) {
            setErrors({ email: 'Enter your email address first.' });
            return;
        }

        setMagicLinkSending(true);
        setErrors({});

        try {
            await api.post('/auth/magic-link', { email });
            setMagicLinkSent(true);
        } finally {
            setMagicLinkSending(false);
        }
    }

    return (
        <>
            <Head title="Log in" />

            <TailuxPasskeyVerify />

            {status && (
                <p className="text-success mb-4 text-center text-sm font-medium">
                    {status}
                </p>
            )}

            <form onSubmit={handleSubmit} autoComplete="off">
                <div className="space-y-4">
                    <Input
                        label="Email address"
                        placeholder="Enter your email"
                        type="email"
                        name="email"
                        required
                        autoFocus
                        autoComplete="email"
                        prefix={<Mail className="size-5" strokeWidth={1.5} />}
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        error={errors.email}
                    />

                    <TailuxPasswordInput
                        label="Password"
                        placeholder="Enter your password"
                        name="password"
                        required
                        autoComplete="current-password"
                        value={password}
                        onChange={(e) => setPassword(e.target.value)}
                        error={errors.password}
                    />
                </div>

                <div className="mt-4 flex items-center justify-between space-x-2">
                    <Checkbox
                        label="Remember me"
                        checked={remember}
                        onChange={(e) => setRemember(e.target.checked)}
                    />
                    <a
                        href={request().url}
                        className="dark:text-dark-300 dark:hover:text-dark-100 dark:focus:text-dark-100 text-xs text-gray-400 transition-colors hover:text-gray-800 focus:text-gray-800"
                    >
                        Forgot Password?
                    </a>
                </div>

                {recaptchaSiteKey && (
                    <div className="mt-4">
                        <Recaptcha
                            siteKey={recaptchaSiteKey}
                            onChange={setRecaptchaToken}
                        />
                        {errors.recaptcha_token && (
                            <p className="text-error mt-1 text-xs">
                                {errors.recaptcha_token}
                            </p>
                        )}
                    </div>
                )}

                <Button
                    type="submit"
                    className="mt-5 w-full"
                    color="primary"
                    disabled={processing}
                >
                    Sign In
                </Button>

                <button
                    type="button"
                    onClick={handleMagicLink}
                    disabled={magicLinkSending}
                    className="text-xs-plus dark:text-dark-300 dark:hover:text-dark-100 mt-3 w-full text-center text-gray-400 underline transition-colors hover:text-gray-800 disabled:opacity-70"
                >
                    {magicLinkSending
                        ? 'Sending...'
                        : 'Email me a sign-in link instead'}
                </button>

                {magicLinkSent && (
                    <p className="text-xs-plus text-success mt-3 text-center">
                        If that account exists, a sign-in link has been sent.
                    </p>
                )}
            </form>

            <div className="my-7 flex items-center space-x-3 text-xs">
                <div className="dark:bg-dark-500 h-px flex-1 bg-gray-200" />
                <p>OR</p>
                <div className="dark:bg-dark-500 h-px flex-1 bg-gray-200" />
            </div>

            <SocialLoginButtons />
        </>
    );
}

Login.layout = {
    title: 'Welcome Back',
    description: 'Please sign in to continue',
};
