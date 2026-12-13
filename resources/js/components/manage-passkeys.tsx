import { router } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import PasskeyItem from '@/components/passkey-item';
import PasskeyRegistration from '@/components/passkey-register';
import { SettingsSubsection } from '@/components/settings-section';
import { api } from '@/lib/api';
import type { Passkey } from '@/types/auth';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

const EmptyState = () => {
    return (
        <div className="p-8 text-center">
            <div className="dark:bg-dark-600 mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-100">
                <KeyRound className="dark:text-dark-300 h-7 w-7 text-gray-400" />
            </div>
            <p className="dark:text-dark-100 font-medium text-gray-800">
                No passkeys yet
            </p>
            <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                Add a passkey to sign in without a password
            </p>
        </div>
    );
};

export default function ManagePasskeys(props: Props) {
    const passkeys = props.passkeys ?? [];

    const handleDelete = async (id: number, onError: () => void) => {
        try {
            await api.delete(`/auth/passkeys/${id}`);
            router.reload({ only: ['passkeys'] });
        } catch {
            onError();
        }
    };

    const handleRegisterSuccess = () => {
        router.reload({ only: ['passkeys'] });
    };

    if (!(props.canManagePasskeys ?? false)) {
        return null;
    }

    return (
        <SettingsSubsection
            title="Passkeys"
            description="Manage your passkeys for passwordless sign-in."
        >
            <div className="dark:border-dark-500 mt-4 overflow-hidden rounded-lg border border-gray-200">
                {passkeys.length > 0 ? (
                    passkeys.map((passkey) => (
                        <PasskeyItem
                            key={passkey.id}
                            passkey={passkey}
                            onDelete={handleDelete}
                        />
                    ))
                ) : (
                    <EmptyState />
                )}
            </div>

            <div className="mt-4">
                <PasskeyRegistration onSuccess={handleRegisterSuccess} />
            </div>
        </SettingsSubsection>
    );
}
