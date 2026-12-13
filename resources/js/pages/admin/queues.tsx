import { Head, Link } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { edit } from '@/routes/admin/queues';
import { edit as editMonitoring } from '@/routes/monitoring';
import { Badge, Card, Spinner } from '@tailux/components/ui';

type ThroughputRow = {
    key: string;
    type: string;
    count: number;
};

type FailedJob = {
    connection: string;
    queue: string;
    exception: string;
    failed_at: string;
};

type QueuesStatus = {
    pulse_enabled: boolean;
    throughput: ThroughputRow[];
    failed_jobs: FailedJob[];
};

const TYPE_COLOR: Record<string, 'success' | 'error' | 'warning' | 'neutral'> = {
    processed: 'success',
    failed: 'error',
    released: 'warning',
    queued: 'neutral',
    processing: 'neutral',
};

export default function Queues() {
    const [status, setStatus] = useState<QueuesStatus | null>(null);
    const [loading, setLoading] = useState(true);

    const fetchStatus = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: QueuesStatus }>('/queues');
            setStatus(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    return (
        <>
            <Head title="Queues" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Queues</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Job throughput (last 24h) and recent failures.</p>
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : !status?.pulse_enabled ? (
                    <Card className="p-6 text-center">
                        <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Performance Monitoring is off</p>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Queue throughput is read from Pulse. Enable{' '}
                            <Link href={editMonitoring()} className="text-primary-600 hover:underline">
                                Performance Monitoring
                            </Link>
                            , or install a dedicated queue monitor package for per-job detail.
                        </p>
                    </Card>
                ) : (
                    <>
                        <Card className="p-0">
                            {status.throughput.length > 0 ? (
                                <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                    {status.throughput.map((row) => (
                                        <li key={`${row.key}-${row.type}`} className="flex items-center justify-between gap-4 p-4">
                                            <span className="dark:text-dark-100 text-sm font-medium text-gray-800">{row.key}</span>
                                            <div className="flex items-center gap-2">
                                                <Badge variant="soft" color={TYPE_COLOR[row.type] ?? 'neutral'} className="capitalize">
                                                    {row.type}
                                                </Badge>
                                                <span className="dark:text-dark-300 text-sm text-gray-500">{row.count}</span>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="dark:text-dark-300 p-6 text-center text-sm text-gray-500">No job activity in the last 24 hours.</p>
                            )}
                        </Card>

                        <Card className="p-0">
                            <div className="dark:border-dark-600 border-b border-gray-100 p-4">
                                <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Recent failed jobs</p>
                            </div>
                            {status.failed_jobs.length > 0 ? (
                                <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                    {status.failed_jobs.map((job, index) => (
                                        <li key={index} className="p-4">
                                            <div className="flex items-center justify-between gap-4">
                                                <span className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                                    {job.connection} / {job.queue}
                                                </span>
                                                <span className="dark:text-dark-300 text-xs text-gray-500">
                                                    {new Date(job.failed_at).toLocaleString()}
                                                </span>
                                            </div>
                                            <p className="dark:text-dark-300 mt-1 truncate text-xs text-gray-500">{job.exception}</p>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="dark:text-dark-300 p-6 text-center text-sm text-gray-500">No failed jobs.</p>
                            )}
                        </Card>
                    </>
                )}
            </div>
        </>
    );
}

Queues.layout = {
    breadcrumbs: [
        {
            title: 'Queues',
            href: edit(),
        },
    ],
};
