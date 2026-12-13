import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { PlayCircle } from 'lucide-react';
import { api } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { edit } from '@/routes/admin/scheduled-tasks';
import { Badge, Button, Card, Spinner } from '@tailux/components/ui';

type ScheduledTask = {
    id: number;
    name: string;
    cron_expression: string;
    last_started_at: string | null;
    last_finished_at: string | null;
    last_failed_at: string | null;
    grace_time_in_minutes: number;
    expected_at: string | null;
    overdue: boolean;
};

export default function ScheduledTasks() {
    const { auth } = usePage().props;
    const canRun = userCan(auth.user, 'schedule-monitoring.settings.manage');

    const [tasks, setTasks] = useState<ScheduledTask[]>([]);
    const [loading, setLoading] = useState(true);
    const [runningId, setRunningId] = useState<number | null>(null);

    const fetchTasks = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: ScheduledTask[] }>('/scheduled-tasks');
            setTasks(data);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchTasks();
    }, [fetchTasks]);

    async function runNow(task: ScheduledTask) {
        setRunningId(task.id);

        try {
            await api.post(`/scheduled-tasks/${task.id}/run`, {}, { successMessage: `Ran "${task.name}".` });
            await fetchTasks();
        } finally {
            setRunningId(null);
        }
    }

    return (
        <>
            <Head title="Scheduled Tasks" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Scheduled Tasks</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Every monitored task's cron schedule and last run. Run <code>php artisan schedule-monitor:sync</code> after
                        adding a new one.
                    </p>
                </div>

                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <Card className="p-0">
                        {tasks.length > 0 ? (
                            <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                {tasks.map((task) => (
                                    <li key={task.id} className="flex items-center justify-between gap-4 p-4">
                                        <div className="min-w-0">
                                            <p className="dark:text-dark-100 text-sm font-medium text-gray-800">{task.name}</p>
                                            <p className="dark:text-dark-300 mt-0.5 text-xs text-gray-500">
                                                <code>{task.cron_expression}</code>
                                                {' · last ran '}
                                                {task.last_finished_at ? new Date(task.last_finished_at).toLocaleString() : 'never'}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <Badge variant="soft" color={task.overdue ? 'error' : task.last_failed_at ? 'warning' : 'success'}>
                                                {task.overdue ? 'Overdue' : task.last_failed_at ? 'Previously failed' : 'On schedule'}
                                            </Badge>
                                            {canRun && (
                                                <Button
                                                    variant="outlined"
                                                    className="gap-1.5"
                                                    disabled={runningId === task.id}
                                                    onClick={() => runNow(task)}
                                                >
                                                    {runningId === task.id ? <Spinner className="size-3.5" /> : <PlayCircle className="size-3.5" />}
                                                    Run now
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="dark:text-dark-300 p-6 text-center text-sm text-gray-500">
                                No monitored tasks yet — run <code>php artisan schedule-monitor:sync</code>.
                            </p>
                        )}
                    </Card>
                )}
            </div>
        </>
    );
}

ScheduledTasks.layout = {
    breadcrumbs: [
        {
            title: 'Scheduled Tasks',
            href: edit(),
        },
    ],
};
