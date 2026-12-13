import { useCallback, useEffect, useState } from 'react';
import { SettingsSubsection } from '@/components/settings-section';
import { api, ApiError } from '@/lib/api';
import { Button } from '@tailux/components/ui';

type SocialAccount = {
    id: number;
    provider: 'google' | 'github';
    created_at: string;
};

const PROVIDERS: { id: 'google' | 'github'; label: string; logo: string }[] = [
    { id: 'google', label: 'Sign in with Google', logo: '/images/logos/google.svg' },
    { id: 'github', label: 'Sign in with GitHub', logo: '/images/logos/github.svg' },
];

export default function ManageSocialAccounts() {
    const [accounts, setAccounts] = useState<SocialAccount[]>([]);
    const [unlinkingId, setUnlinkingId] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);

    const fetchAccounts = useCallback(async () => {
        const { data } = await api.get<{ data: SocialAccount[] }>(
            '/social-accounts',
        );
        setAccounts(data);
    }, []);

    useEffect(() => {
        void fetchAccounts();
    }, [fetchAccounts]);

    async function handleUnlink(id: number) {
        setUnlinkingId(id);
        setError(null);

        try {
            await api.delete(`/social-accounts/${id}`);
            await fetchAccounts();
        } catch (e) {
            setError(
                e instanceof ApiError
                    ? (e.fieldError('provider') ?? e.message)
                    : 'Something went wrong.',
            );
        } finally {
            setUnlinkingId(null);
        }
    }

    return (
        <SettingsSubsection
            title="Linked Accounts"
            description="Manage your linked accounts and their permissions."
        >
            <div className="mt-4 space-y-4">
                {PROVIDERS.map(({ id, label, logo }) => {
                    const account = accounts.find((a) => a.provider === id);

                    return (
                        <div
                            key={id}
                            className="flex items-center justify-between space-x-2"
                        >
                            <div className="flex min-w-0 items-center space-x-4">
                                <div className="size-12">
                                    <img
                                        className="h-full w-full"
                                        src={logo}
                                        alt=""
                                    />
                                </div>
                                <p className="truncate font-medium">{label}</p>
                            </div>

                            {account ? (
                                <Button
                                    className="text-xs-plus h-8 rounded-full px-3"
                                    variant="outlined"
                                    color="error"
                                    disabled={unlinkingId === account.id}
                                    onClick={() => handleUnlink(account.id)}
                                >
                                    Disconnect
                                </Button>
                            ) : (
                                <Button
                                    component="a"
                                    href={`/api/v1/auth/${id}/redirect`}
                                    className="text-xs-plus h-8 rounded-full px-3"
                                    variant="outlined"
                                >
                                    Connect
                                </Button>
                            )}
                        </div>
                    );
                })}
            </div>

            {error && <p className="text-error mt-2 text-sm">{error}</p>}
        </SettingsSubsection>
    );
}
