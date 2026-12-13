import { Head } from '@inertiajs/react';
import { CheckCheck } from 'lucide-react';
import { DeleteAction } from '@/components/action-icon';
import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { index as notificationsIndex } from '@/routes/notifications';
import type { AppNotification } from '@/layouts/tailux/notification-bell';
import {
    Badge,
    Button,
    Card,
    Pagination,
    Spinner,
} from '@tailux/components/ui';

type Paginated<T> = {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
};

const FILTERS = [
    { value: false, label: 'All' },
    { value: true, label: 'Unread' },
] as const;

export default function NotificationsIndex() {
    const [notifications, setNotifications] = useState<AppNotification[]>([]);
    const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 });
    const [loading, setLoading] = useState(true);
    const [unreadOnly, setUnreadOnly] = useState(false);
    const [page, setPage] = useState(1);

    const fetchNotifications = useCallback(async (targetPage: number, onlyUnread: boolean) => {
        setLoading(true);

        try {
            const params = new URLSearchParams({
                page: String(targetPage),
                per_page: '20',
                ...(onlyUnread ? { unread_only: '1' } : {}),
            });
            const { data, meta } = await api.get<Paginated<AppNotification>>(`/notifications?${params}`);
            setNotifications(data);
            setMeta(meta);
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void fetchNotifications(page, unreadOnly);
    }, [fetchNotifications, page, unreadOnly]);

    function handleFilterChange(onlyUnread: boolean) {
        setUnreadOnly(onlyUnread);
        setPage(1);
    }

    async function markAsRead(notification: AppNotification) {
        if (notification.read_at) {
            return;
        }

        setNotifications((prev) =>
            prev.map((item) =>
                item.id === notification.id ? { ...item, read_at: new Date().toISOString() } : item,
            ),
        );

        await api.patch(`/notifications/${notification.id}/read`);
    }

    async function markAllAsRead() {
        setNotifications((prev) => prev.map((item) => ({ ...item, read_at: item.read_at ?? new Date().toISOString() })));

        await api.patch('/notifications/read-all');
    }

    async function removeNotification(notification: AppNotification) {
        setNotifications((prev) => prev.filter((item) => item.id !== notification.id));

        await api.delete(`/notifications/${notification.id}`);
        void fetchNotifications(page, unreadOnly);
    }

    const hasUnread = notifications.some((notification) => !notification.read_at);

    return (
        <>
            <Head title="Notifications" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">
                            Notifications
                        </h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Everything that's happened on your account — password changes,
                            sign-ins from new devices, and other security events.
                        </p>
                    </div>

                    {hasUnread && (
                        <Button variant="outlined" className="gap-2" onClick={markAllAsRead}>
                            <CheckCheck className="size-4" />
                            Mark all read
                        </Button>
                    )}
                </div>

                <Card className="p-4 sm:p-5">
                    <div className="flex gap-2">
                        {FILTERS.map((filter) => (
                            <Button
                                key={filter.label}
                                className="h-8 px-3 text-sm"
                                variant={unreadOnly === filter.value ? 'filled' : 'flat'}
                                color={unreadOnly === filter.value ? 'primary' : undefined}
                                onClick={() => handleFilterChange(filter.value)}
                            >
                                {filter.label}
                            </Button>
                        ))}
                    </div>

                    <div className="mt-4">
                        {loading ? (
                            <div className="flex justify-center py-8">
                                <Spinner />
                            </div>
                        ) : notifications.length === 0 ? (
                            <p className="dark:text-dark-300 py-8 text-center text-sm text-gray-500">
                                {unreadOnly ? "You're all caught up." : 'No notifications yet.'}
                            </p>
                        ) : (
                            <ul className="divide-y divide-gray-100 dark:divide-dark-600">
                                {notifications.map((notification) => (
                                    <li
                                        key={notification.id}
                                        className="flex items-start gap-3 py-4"
                                    >
                                        <span
                                            className={`mt-1.5 size-2 shrink-0 rounded-full ${
                                                notification.read_at ? 'bg-transparent' : 'bg-primary-500'
                                            }`}
                                        />

                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                                    {notification.subject ?? notification.type}
                                                </p>
                                                {!notification.read_at && (
                                                    <Badge variant="soft" color="primary" className="text-[10px]">
                                                        New
                                                    </Badge>
                                                )}
                                            </div>

                                            {notification.lines.map((line, index) => (
                                                <p
                                                    key={index}
                                                    className="dark:text-dark-300 mt-1 text-sm text-gray-500"
                                                >
                                                    {line}
                                                </p>
                                            ))}

                                            {notification.action_url && notification.action_text && (
                                                <a
                                                    href={notification.action_url}
                                                    className="text-primary-600 dark:text-primary-400 mt-2 inline-block text-sm font-medium hover:underline"
                                                >
                                                    {notification.action_text}
                                                </a>
                                            )}

                                            <p className="dark:text-dark-400 mt-2 text-xs text-gray-400">
                                                {new Date(notification.created_at).toLocaleString()}
                                            </p>
                                        </div>

                                        <div className="flex shrink-0 items-center gap-1">
                                            {!notification.read_at && (
                                                <Button
                                                    variant="flat"
                                                    className="h-8 px-3 text-sm"
                                                    onClick={() => markAsRead(notification)}
                                                >
                                                    Mark read
                                                </Button>
                                            )}
                                            <DeleteAction label="Delete notification" onClick={() => removeNotification(notification)} />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {!loading && meta.last_page > 1 && (
                        <div className="mt-4 flex justify-center">
                            <Pagination total={meta.last_page} value={meta.current_page} onChange={setPage} />
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

NotificationsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Notifications',
            href: notificationsIndex(),
        },
    ],
};
