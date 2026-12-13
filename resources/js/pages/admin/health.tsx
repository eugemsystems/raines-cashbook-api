import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { CheckCircle2, Database, HardDrive, Layers, RefreshCw, XCircle, Zap } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { ICON_CHIP_TONES } from '@/components/action-icon';
import type { ActionTone } from '@/components/action-icon';
import { PieChart } from '@/components/pie-chart';
import { api } from '@/lib/api';
import { edit } from '@/routes/admin/health';
import { Badge, Button, Card, Spinner } from '@tailux/components/ui';

type HealthCheck = {
    name: string;
    label: string;
    status: string;
    summary: string;
    notification_message: string;
    meta: Record<string, unknown>;
};

type HealthStatus = {
    finished_at: string | null;
    ok: boolean;
    checks: HealthCheck[];
};

const STATUS_COLOR: Record<string, 'success' | 'error' | 'warning' | 'neutral'> = {
    ok: 'success',
    warning: 'warning',
    failed: 'error',
    crashed: 'error',
    skipped: 'neutral',
};

const CHECK_ICON: Record<string, LucideIcon> = {
    Database: Database,
    Cache: Zap,
    Queue: Layers,
    UsedDiskSpace: HardDrive,
};

const CHECK_TONE: Record<string, ActionTone> = {
    Database: 'primary',
    Cache: 'orange',
    Queue: 'indigo',
    UsedDiskSpace: 'teal',
};

export default function Health() {
    const [status, setStatus] = useState<HealthStatus | null>(null);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);

    const fetchStatus = useCallback(async (opts?: { silent?: boolean }) => {
        if (!opts?.silent) {
            setLoading(true);
        }

        try {
            const { data } = await api.get<{ data: HealthStatus }>('/health');
            setStatus(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchStatus();
    }, [fetchStatus]);

    async function refresh() {
        setRefreshing(true);

        try {
            await fetchStatus({ silent: true });
        } finally {
            setRefreshing(false);
        }
    }

    const passing = status?.checks.filter((check) => check.status === 'ok').length ?? 0;
    const total = status?.checks.length ?? 0;
    const diskCheck = status?.checks.find((check) => check.name === 'UsedDiskSpace');
    const diskUsedPercentage = Number(diskCheck?.meta?.disk_space_used_percentage ?? 0);

    return (
        <>
            <Head title="System Health" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">System Health</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Database, cache, queue and disk-space checks, refreshed every minute.
                        </p>
                    </div>
                    <Button variant="outlined" onClick={refresh} className="gap-2">
                        {refreshing ? <Spinner className="size-4" /> : <RefreshCw className="size-4" />}
                        Refresh
                    </Button>
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Card className="flex items-center gap-3 p-4">
                                <span className={`flex size-10 shrink-0 items-center justify-center rounded-lg ${status?.ok ? ICON_CHIP_TONES.success : ICON_CHIP_TONES.danger}`}>
                                    {status?.ok ? <CheckCircle2 className="size-5" /> : <XCircle className="size-5" />}
                                </span>
                                <div>
                                    <p className="dark:text-dark-300 text-xs text-gray-500">Overall status</p>
                                    <p className="dark:text-dark-100 text-base font-semibold text-gray-800">{status?.ok ? 'Healthy' : 'Attention needed'}</p>
                                </div>
                            </Card>

                            <Card className="p-4">
                                <p className="dark:text-dark-300 text-xs text-gray-500">Checks passing</p>
                                <p className="dark:text-dark-100 mt-1 text-2xl font-semibold text-gray-800">
                                    {passing}
                                    <span className="dark:text-dark-400 text-base font-normal text-gray-400">/{total}</span>
                                </p>
                            </Card>

                            <Card className="p-4">
                                <p className="dark:text-dark-300 text-xs text-gray-500">Last run</p>
                                <p className="dark:text-dark-100 mt-1 text-base font-semibold text-gray-800">
                                    {status?.finished_at ? new Date(status.finished_at).toLocaleTimeString() : '—'}
                                </p>
                            </Card>
                        </div>

                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2">
                                {status && status.checks.length > 0 ? (
                                    status.checks.map((check) => {
                                        const Icon = CHECK_ICON[check.name] ?? CheckCircle2;
                                        const tone = CHECK_TONE[check.name] ?? 'neutral';

                                        return (
                                            <Card key={check.name} className="p-4">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="flex items-center gap-2.5">
                                                        <span className={`flex size-9 shrink-0 items-center justify-center rounded-lg ${ICON_CHIP_TONES[tone]}`}>
                                                            <Icon className="size-4" />
                                                        </span>
                                                        <p className="dark:text-dark-100 text-sm font-medium text-gray-800">{check.label}</p>
                                                    </div>
                                                    <Badge variant="soft" color={STATUS_COLOR[check.status] ?? 'neutral'} className="shrink-0 capitalize">
                                                        {check.status}
                                                    </Badge>
                                                </div>
                                                <p className="dark:text-dark-300 mt-3 text-sm text-gray-500">{check.summary}</p>
                                            </Card>
                                        );
                                    })
                                ) : (
                                    <Card className="p-6 text-center sm:col-span-2">
                                        <p className="dark:text-dark-300 text-sm text-gray-500">
                                            No results yet — checks run once a minute via the scheduler.
                                        </p>
                                    </Card>
                                )}
                            </div>

                            <Card className="p-4">
                                <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Disk usage</p>
                                {diskCheck ? (
                                    <div className="mt-3">
                                        <PieChart
                                            size={120}
                                            segments={[
                                                { label: 'Used', value: diskUsedPercentage, color: diskUsedPercentage > 90 ? '#ef4444' : diskUsedPercentage > 70 ? '#f59e0b' : '#6366f1' },
                                                { label: 'Free', value: 100 - diskUsedPercentage, color: '#e5e7eb' },
                                            ]}
                                        />
                                    </div>
                                ) : (
                                    <p className="dark:text-dark-300 mt-3 text-sm text-gray-500">No disk data yet.</p>
                                )}
                            </Card>
                        </div>
                    </>
                )}

                {status?.finished_at && (
                    <p className="dark:text-dark-400 text-xs text-gray-400">
                        Last run: {new Date(status.finished_at).toLocaleString()}
                    </p>
                )}
            </div>
        </>
    );
}

Health.layout = {
    breadcrumbs: [
        {
            title: 'System Health',
            href: edit(),
        },
    ],
};
