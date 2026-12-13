import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { api } from '@/lib/api';
import { Button } from '@tailux/components/ui';

export default function VerifyEmail() {
    const [processing, setProcessing] = useState(false);
    const [sent, setSent] = useState(false);

    async function handleResend() {
        setProcessing(true);

        try {
            await api.post('/auth/email/verification-notification');
            setSent(true);
        } finally {
            setProcessing(false);
        }
    }

    async function handleLogout() {
        try {
            await api.post('/auth/logout');
        } finally {
            router.flushAll();
            router.visit('/login');
        }
    }

    return (
        <>
            <Head title="Email verification" />

            {sent && (
                <p className="text-success mb-4 text-center text-sm font-medium">
                    A new verification link has been sent to the email address
                    you provided during registration.
                </p>
            )}

            <div className="space-y-6 text-center">
                <Button
                    className="w-full"
                    variant="outlined"
                    disabled={processing}
                    onClick={handleResend}
                >
                    Resend verification email
                </Button>

                <button
                    type="button"
                    onClick={handleLogout}
                    className="text-xs-plus dark:text-dark-300 dark:hover:text-dark-100 mx-auto block text-gray-400 underline transition-colors hover:text-gray-800"
                >
                    Log out
                </button>
            </div>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verify Your Email',
    description:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
