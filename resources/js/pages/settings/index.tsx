import { Head, usePage } from '@inertiajs/react';
import { Avatar, Badge, Card } from '@tailux/components/ui';

export default function SettingsIndex() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Settings" />

            <Card className="p-5">
                <div className="flex flex-wrap items-center gap-4">
                    <Avatar size={16} src={auth.user.avatar_url} name={auth.user.name} initialColor="auto" />
                    <div className="min-w-0">
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">{auth.user.name}</h1>
                        <p className="dark:text-dark-300 text-sm text-gray-500">{auth.user.email}</p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {auth.user.email_verified_at ? (
                                <Badge color="success" variant="soft">
                                    Email verified
                                </Badge>
                            ) : (
                                <Badge color="warning" variant="soft">
                                    Email unverified
                                </Badge>
                            )}
                            {auth.user.two_factor_enabled ? (
                                <Badge color="success" variant="soft">
                                    Two-factor enabled
                                </Badge>
                            ) : (
                                <Badge color="neutral" variant="soft">
                                    Two-factor off
                                </Badge>
                            )}
                        </div>
                    </div>
                </div>

                <p className="dark:text-dark-300 mt-5 text-sm text-gray-500">
                    Pick a section from the list on the left — your personal account settings, and
                    — if you hold the right permissions — the system-wide settings that affect
                    everyone else.
                </p>
            </Card>
        </>
    );
}
