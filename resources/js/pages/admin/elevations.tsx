import { Head } from '@inertiajs/react';
import clsx from 'clsx';
import { Clock, LogOut } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { RevokeAction } from '@/components/action-icon';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { api, ApiError } from '@/lib/api';
import { edit } from '@/routes/admin/elevations';
import { Badge, Card, Checkbox, Spinner } from '@tailux/components/ui';

type Elevation = {
    id: number;
    user_id: number;
    user_name: string;
    user_email: string;
    granted_by_id: number;
    granted_by_name: string;
    role: string | null;
    reason: string;
    expires_at: string;
    ended_at: string | null;
    is_active: boolean;
    created_at: string;
};

type Paginated<T> = {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
};

/** "in 2h 15m" / "in 40m" until an active grant expires. */
function timeLeft(expiresAt: string): string {
    const minutes = Math.max(0, Math.round((new Date(expiresAt).getTime() - Date.now()) / 60000));

    if (minutes < 60) {
        return `${minutes}m left`;
    }

    return `${Math.floor(minutes / 60)}h ${minutes % 60}m left`;
}

export default function Elevations() {
    const [elevations, setElevations] = useState<Elevation[]>([]);
    const [loading, setLoading] = useState(true);
    const [activeOnly, setActiveOnly] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [revoking, setRevoking] = useState<Elevation | null>(null);
    const [processing, setProcessing] = useState(false);

    const fetchElevations = useCallback(async (onlyActive: boolean) => {
        setLoading(true);

        try {
            const { data } = await api.get<Paginated<Elevation>>(
                `/admin/elevations${onlyActive ? '?active_only=1' : ''}`,
            );
            setElevations(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchElevations(activeOnly);
    }, [activeOnly, fetchElevations]);

    async function revoke() {
        if (!revoking) {
            return;
        }

        setError(null);
        setProcessing(true);

        try {
            await api.post(`/admin/elevations/${revoking.id}/revoke`, undefined, {
                successMessage: `Access revoked for ${revoking.user_name}.`,
            });
            setRevoking(null);
            await fetchElevations(activeOnly);
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Something went wrong.');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Elevated Access" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">
                        Elevated Access
                    </h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Temporary, just-in-time admin grants — each one expires on its own; revoke
                        early if it's no longer needed.
                    </p>
                </div>

                {error && (
                    <div className="text-error dark:text-error-lighter text-sm">
                        {error}
                    </div>
                )}

                <Checkbox
                    label="Active only"
                    checked={activeOnly}
                    onChange={(e) => setActiveOnly(e.target.checked)}
                />

                {loading ? (
                    <div className="flex justify-center py-12">
                        <Spinner />
                    </div>
                ) : elevations.length === 0 ? (
                    <Card className="p-8 text-center text-sm text-gray-500">
                        No elevations found.
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {elevations.map((elevation) => (
                            <Card
                                key={elevation.id}
                                className={clsx(
                                    'flex overflow-hidden p-0 transition-all hover:-translate-y-0.5 hover:shadow-lg',
                                    !elevation.is_active && 'opacity-75',
                                )}
                            >
                                <div
                                    className={clsx(
                                        'w-1.5 shrink-0 bg-gradient-to-b',
                                        elevation.is_active
                                            ? 'from-success-lighter to-success'
                                            : 'from-gray-300 to-gray-400 dark:from-dark-400 dark:to-dark-500',
                                    )}
                                />

                                <div className="flex min-w-0 flex-1 flex-col p-5">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex min-w-0 items-center gap-3">
                                            <div
                                                className={clsx(
                                                    'flex size-11 shrink-0 items-center justify-center rounded-xl',
                                                    elevation.is_active
                                                        ? 'bg-success/10 text-success'
                                                        : 'dark:bg-dark-600 bg-gray-100 text-gray-500',
                                                )}
                                            >
                                                <Clock className="size-5" />
                                            </div>
                                            <div className="min-w-0">
                                                <h3 className="dark:text-dark-50 truncate text-base font-semibold text-gray-800">
                                                    {elevation.user_name}
                                                </h3>
                                                <p className="dark:text-dark-300 truncate text-xs text-gray-500">
                                                    {elevation.user_email}
                                                </p>
                                            </div>
                                        </div>

                                        {elevation.is_active ? (
                                            <Badge color="success" variant="soft">
                                                Active
                                            </Badge>
                                        ) : (
                                            <Badge color="neutral" variant="soft">
                                                Ended
                                            </Badge>
                                        )}
                                    </div>

                                    <p className="dark:text-dark-100 mt-4 text-sm text-gray-700">{elevation.reason}</p>

                                    <dl className="dark:text-dark-300 mt-3 space-y-1 text-xs text-gray-500">
                                        <div className="flex justify-between gap-3">
                                            <dt>Role lent</dt>
                                            <dd className="font-medium">{elevation.role ?? '—'}</dd>
                                        </div>
                                        <div className="flex justify-between gap-3">
                                            <dt>Granted by</dt>
                                            <dd className="font-medium">{elevation.granted_by_name}</dd>
                                        </div>
                                        <div className="flex justify-between gap-3">
                                            <dt>{elevation.is_active ? 'Expires' : 'Ended'}</dt>
                                            <dd className="text-right font-medium">
                                                {new Date(elevation.ended_at ?? elevation.expires_at).toLocaleString()}
                                                {elevation.is_active && ` · ${timeLeft(elevation.expires_at)}`}
                                            </dd>
                                        </div>
                                    </dl>

                                    {elevation.is_active && (
                                        <div className="dark:border-dark-500 mt-4 flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                                            <RevokeAction
                                                label={`Revoke access for ${elevation.user_name}`}
                                                onClick={() => setRevoking(elevation)}
                                            />
                                        </div>
                                    )}
                                </div>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            <ConfirmDialog
                open={revoking !== null}
                onOpenChange={(open) => !open && setRevoking(null)}
                title="Revoke elevated access?"
                description={`${revoking?.user_name ?? 'This user'} loses their temporary admin access immediately.`}
                confirmLabel="Revoke access"
                tone="orange"
                icon={LogOut}
                processing={processing}
                onConfirm={revoke}
            />
        </>
    );
}

Elevations.layout = {
    breadcrumbs: [
        {
            title: 'Elevated Access',
            href: edit(),
        },
    ],
};
