import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import { Button, InputErrorMsg, Spinner } from '@tailux/components/ui';

type Props = {
    routes?: {
        options: string;
        submit: string;
    };
    label?: string;
    loadingLabel?: string;
    separator?: string;
    redirectTo?: string;
};

const DEFAULT_ROUTES = {
    options: '/api/v1/auth/passkeys/login/options',
    submit: '/api/v1/auth/passkeys/login',
};

export default function TailuxPasskeyVerify({
    routes = DEFAULT_ROUTES,
    label,
    loadingLabel,
    separator,
    redirectTo,
}: Props = {}) {
    const { verify, isLoading, error, isSupported } = usePasskeyVerify({
        routes,
        onSuccess: (response) => {
            router.visit(redirectTo ?? response.redirect ?? '/dashboard');
        },
    });

    if (!isSupported) {
        return null;
    }

    return (
        <>
            <Button
                type="button"
                variant="outlined"
                className="w-full gap-2"
                onClick={verify}
                disabled={isLoading}
            >
                {isLoading ? (
                    <Spinner className="size-4" />
                ) : (
                    <KeyRound className="size-4" strokeWidth={1.5} />
                )}
                {isLoading
                    ? (loadingLabel ?? 'Authenticating...')
                    : (label ?? 'Sign in with a passkey')}
            </Button>
            <InputErrorMsg when={!!error} className="text-center">
                {error}
            </InputErrorMsg>

            <div className="my-6 flex items-center space-x-3 text-xs">
                <div className="dark:bg-dark-500 h-px flex-1 bg-gray-200" />
                <p>{separator ?? 'Or continue with email'}</p>
                <div className="dark:bg-dark-500 h-px flex-1 bg-gray-200" />
            </div>
        </>
    );
}
