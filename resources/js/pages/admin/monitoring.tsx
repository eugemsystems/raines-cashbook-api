import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Eraser, ExternalLink } from 'lucide-react';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { api } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { edit } from '@/routes/admin/monitoring';
import { Badge, Button, Card, Spinner } from '@tailux/components/ui';

type MonitoringStatus = {
    pulse_enabled: boolean;
    error_tracking_enabled: boolean;
    error_tracking_provider: string;
    sentry_configured: boolean;
    flare_configured: boolean;
    recent_exceptions: { class: string; location: string | null; last_seen: string }[];
};

export default function Monitoring() {
    const { auth } = usePage().props;
    const can = (permission: string) => userCan(auth.user, permission);

    const [status, setStatus] = useState<MonitoringStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [selected, setSelected] = useState<{ class: string; location: string | null } | null>(null);
    const [logEntries, setLogEntries] = useState<string[] | null>(null);
    const [logLoading, setLogLoading] = useState(false);
    const [clearOpen, setClearOpen] = useState(false);
    const [clearing, setClearing] = useState(false);

    const fetchStatus = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: MonitoringStatus }>('/monitoring');
            setStatus(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    async function openException(exception: { class: string; location: string | null }) {
        setSelected(exception);
        setLogEntries(null);
        setLogLoading(true);

        try {
            const { data } = await api.get<{ data: string[] }>(`/monitoring/logs?search=${encodeURIComponent(exception.class)}`);
            setLogEntries(data);
        } finally {
            setLogLoading(false);
        }
    }

    async function clearLogs() {
        setClearing(true);

        try {
            await api.post('/monitoring/logs/clear', {}, { successMessage: 'Logs cleared.' });
            setClearOpen(false);
            await fetchStatus();
        } finally {
            setClearing(false);
        }
    }

    const providerConfigured = status?.error_tracking_provider === 'sentry' ? status.sentry_configured : status?.flare_configured;

    return (
        <>
            <Head title="Monitoring" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Monitoring</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Performance dashboards and recent exceptions.</p>
                    </div>
                    {can('monitoring.settings.manage') && (
                        <Button variant="outlined" color="error" className="gap-2" onClick={() => setClearOpen(true)}>
                            <Eraser className="size-4" />
                            Clear logs
                        </Button>
                    )}
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Card className="flex items-center justify-between gap-4 p-4">
                                <div>
                                    <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Pulse</p>
                                    <Badge variant="soft" color={status?.pulse_enabled ? 'success' : 'neutral'} className="mt-1">
                                        {status?.pulse_enabled ? 'Enabled' : 'Disabled'}
                                    </Badge>
                                </div>
                                <a href="/pulse" target="_blank" rel="noreferrer">
                                    <Button variant="outlined" className="gap-2">
                                        Open dashboard
                                        <ExternalLink className="size-4" />
                                    </Button>
                                </a>
                            </Card>

                            <Card className="p-4">
                                <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Error tracking</p>
                                <div className="mt-1 flex items-center gap-2">
                                    <Badge variant="soft" color={status?.error_tracking_enabled ? 'success' : 'neutral'}>
                                        {status?.error_tracking_enabled ? 'Enabled' : 'Disabled'}
                                    </Badge>
                                    {status?.error_tracking_enabled && (
                                        <Badge variant="soft" color={providerConfigured ? 'primary' : 'warning'} className="capitalize">
                                            {status.error_tracking_provider}
                                            {!providerConfigured && ' — no key set'}
                                        </Badge>
                                    )}
                                </div>
                            </Card>
                        </div>

                        <Card className="p-0">
                            <div className="dark:border-dark-600 border-b border-gray-100 p-4">
                                <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Recent exceptions</p>
                                <p className="dark:text-dark-300 mt-0.5 text-xs text-gray-500">
                                    From Pulse — enable it above to populate this list. Click a row to see its full log.
                                </p>
                            </div>
                            {status && status.recent_exceptions.length > 0 ? (
                                <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                    {status.recent_exceptions.map((exception, index) => (
                                        <li key={`${exception.class}-${index}`}>
                                            <button
                                                type="button"
                                                onClick={() => openException(exception)}
                                                className="flex w-full items-center justify-between gap-4 p-4 text-left transition-colors hover:bg-gray-50 dark:hover:bg-dark-600"
                                            >
                                                <div className="min-w-0">
                                                    <p className="dark:text-dark-100 truncate text-sm font-medium text-gray-800">{exception.class}</p>
                                                    {exception.location && (
                                                        <p className="dark:text-dark-300 mt-0.5 truncate text-xs text-gray-500">{exception.location}</p>
                                                    )}
                                                </div>
                                                <span className="dark:text-dark-300 shrink-0 text-xs text-gray-500">
                                                    {new Date(exception.last_seen).toLocaleString()}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="dark:text-dark-300 p-6 text-center text-sm text-gray-500">No exceptions recorded recently.</p>
                            )}
                        </Card>
                    </>
                )}
            </div>

            <Dialog open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
                <DialogContent className="sm:max-w-3xl">
                    <DialogTitle className="truncate">{selected?.class}</DialogTitle>
                    <DialogDescription>{selected?.location ?? 'Full log entries matching this exception.'}</DialogDescription>

                    {logLoading ? (
                        <div className="flex justify-center py-8">
                            <Spinner />
                        </div>
                    ) : logEntries && logEntries.length > 0 ? (
                        <div className="dark:bg-dark-800 max-h-[60vh] space-y-3 overflow-y-auto rounded-lg bg-gray-900 p-4">
                            {logEntries.map((entry, index) => (
                                <pre key={index} className="font-mono text-xs whitespace-pre-wrap text-gray-200">
                                    {entry}
                                </pre>
                            ))}
                        </div>
                    ) : (
                        <p className="dark:text-dark-300 py-4 text-sm text-gray-500">
                            No matching log entries — the log may already have been cleared, or this occurrence predates the current log file.
                        </p>
                    )}
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={clearOpen}
                onOpenChange={setClearOpen}
                title="Clear all logs?"
                description="This empties the application log files and removes every recorded exception from Pulse. This can't be undone."
                confirmLabel="Clear logs"
                tone="danger"
                icon={Eraser}
                processing={clearing}
                onConfirm={clearLogs}
            />
        </>
    );
}

Monitoring.layout = {
    breadcrumbs: [
        {
            title: 'Monitoring',
            href: edit(),
        },
    ],
};
