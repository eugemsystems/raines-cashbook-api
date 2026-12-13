import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { PlayCircle } from 'lucide-react';
import { api } from '@/lib/api';
import { edit } from '@/routes/admin/backups';
import { Badge, Button, Card, Spinner } from '@tailux/components/ui';

type Backup = {
    path: string;
    date: string;
    size_in_bytes: number;
};

type BackupsStatus = {
    disk: string;
    healthy: boolean;
    connection_error: string | null;
    backups: Backup[];
};

function formatSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export default function Backups() {
    const [status, setStatus] = useState<BackupsStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [running, setRunning] = useState(false);

    const fetchStatus = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: BackupsStatus }>('/backups');
            setStatus(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    async function runNow() {
        setRunning(true);

        try {
            await api.post('/backups/run', {}, { successMessage: 'Backup started — refresh in a moment to see it listed.' });
        } finally {
            setRunning(false);
        }
    }

    return (
        <>
            <Head title="Backups" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Backups</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Database and file backup history.</p>
                    </div>
                    <Button onClick={runNow} disabled={running} className="gap-2">
                        {running ? <Spinner className="size-4" /> : <PlayCircle className="size-4" />}
                        Run backup now
                    </Button>
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <Card className="flex items-center justify-between gap-4 p-4">
                            <span className="dark:text-dark-300 text-sm text-gray-500">
                                Destination disk: <span className="font-medium">{status?.disk}</span>
                            </span>
                            <Badge variant="soft" color={status?.healthy ? 'success' : 'error'}>
                                {status?.healthy ? 'Healthy' : (status?.connection_error ?? 'Stale')}
                            </Badge>
                        </Card>

                        <Card className="p-0">
                            {status && status.backups.length > 0 ? (
                                <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                    {status.backups
                                        .slice()
                                        .sort((a, b) => new Date(b.date).getTime() - new Date(a.date).getTime())
                                        .map((backup) => (
                                            <li key={backup.path} className="flex items-center justify-between gap-4 p-4">
                                                <div className="min-w-0">
                                                    <p className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                                        {new Date(backup.date).toLocaleString()}
                                                    </p>
                                                    <p className="dark:text-dark-300 mt-0.5 truncate text-xs text-gray-500">{backup.path}</p>
                                                </div>
                                                <span className="dark:text-dark-300 shrink-0 text-sm text-gray-500">
                                                    {formatSize(backup.size_in_bytes)}
                                                </span>
                                            </li>
                                        ))}
                                </ul>
                            ) : (
                                <p className="dark:text-dark-300 p-6 text-center text-sm text-gray-500">No backups yet.</p>
                            )}
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}

Backups.layout = {
    breadcrumbs: [
        {
            title: 'Backups',
            href: edit(),
        },
    ],
};
