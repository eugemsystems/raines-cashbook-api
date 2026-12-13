import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { AlertTriangle, PowerOff } from 'lucide-react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { api } from '@/lib/api';
import { edit } from '@/routes/admin/maintenance';
import { Badge, Button, Card, Spinner } from '@tailux/components/ui';

type MaintenanceStatus = {
    active: boolean;
    message: string | null;
    eta: string | null;
    has_bypass_secret: boolean;
};

export default function Maintenance() {
    const [status, setStatus] = useState<MaintenanceStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [processing, setProcessing] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const fetchStatus = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: MaintenanceStatus }>('/maintenance');
            setStatus(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    async function enable() {
        setProcessing(true);

        try {
            await api.post('/maintenance/down', {}, { successMessage: 'Maintenance mode is now on.' });
            await fetchStatus();
            setConfirmOpen(false);
        } finally {
            setProcessing(false);
        }
    }

    async function disable() {
        setProcessing(true);

        try {
            await api.post('/maintenance/up', {}, { successMessage: 'Maintenance mode is now off.' });
            await fetchStatus();
        } finally {
            setProcessing(false);
        }
    }

    return (
        <>
            <Head title="Maintenance" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Maintenance</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Flip the site into (or out of) maintenance mode. The message, ETA and bypass secret come from Settings → Maintenance.
                    </p>
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <Card className="flex flex-wrap items-center justify-between gap-4 p-6">
                        <div className="flex items-center gap-3">
                            <Badge variant="soft" color={status?.active ? 'error' : 'success'} className="px-3 py-1 text-sm">
                                {status?.active ? 'Down for maintenance' : 'Live'}
                            </Badge>
                            {status?.active && !status.has_bypass_secret && (
                                <span className="flex items-center gap-1 text-xs text-warning">
                                    <AlertTriangle className="size-3.5" /> No bypass secret configured
                                </span>
                            )}
                        </div>

                        {status?.active ? (
                            <Button color="success" onClick={disable} disabled={processing} className="gap-2">
                                {processing && <Spinner className="size-4" />}
                                Bring the site back up
                            </Button>
                        ) : (
                            <Button color="error" onClick={() => setConfirmOpen(true)} disabled={processing} className="gap-2">
                                <PowerOff className="size-4" />
                                Put the site into maintenance
                            </Button>
                        )}
                    </Card>
                )}

                {status && (
                    <Card className="p-6">
                        <p className="dark:text-dark-400 text-xs font-medium tracking-wide text-gray-400 uppercase">
                            Configured for next time
                        </p>
                        <p className="dark:text-dark-100 mt-2 text-sm text-gray-800">
                            {status.message || 'No custom message set — a generic one will be shown.'}
                        </p>
                        {status.eta && <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Estimated return: {status.eta}</p>}
                    </Card>
                )}
            </div>

            <ConfirmDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Put the site into maintenance?"
                description="Every visitor without the bypass secret will see the maintenance page until you bring the site back up."
                confirmLabel="Put into maintenance"
                tone="danger"
                processing={processing}
                onConfirm={enable}
            />
        </>
    );
}

Maintenance.layout = {
    breadcrumbs: [
        {
            title: 'Maintenance',
            href: edit(),
        },
    ],
};
