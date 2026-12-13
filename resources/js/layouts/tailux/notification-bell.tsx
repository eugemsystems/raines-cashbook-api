import { Link, usePage } from '@inertiajs/react';
import { Bell, Check, CheckCheck } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { api } from '@/lib/api';
import { index as notificationsIndex } from '@/routes/notifications';
import { Button, Spinner } from '@tailux/components/ui';

type AppNotification = {
    id: string;
    type: string;
    subject: string | null;
    lines: string[];
    action_text: string | null;
    action_url: string | null;
    level: string;
    read_at: string | null;
    created_at: string;
};

const POLL_INTERVAL_MS = 30_000;

/**
 * Every security event (password changes, new-device sign-ins, etc.) always
 * writes an in-app database notification regardless of which extra channels
 * Communications settings enable — this is where the user actually sees
 * those, independent of email/Slack/SMS/etc.
 */
export default function NotificationBell() {
    const { auth } = usePage().props;
    const [unreadCount, setUnreadCount] = useState(0);
    const [notifications, setNotifications] = useState<AppNotification[]>([]);
    const [loading, setLoading] = useState(false);
    const [open, setOpen] = useState(false);

    const fetchUnreadCount = useCallback(async () => {
        try {
            const { count } = await api.get<{ count: number }>('/notifications/unread-count');
            setUnreadCount(count);
        } catch {
            // Polling — a transient failure just tries again next interval.
        }
    }, []);

    useEffect(() => {
        if (!auth.user) {
            return;
        }

        void fetchUnreadCount();
        const interval = setInterval(() => void fetchUnreadCount(), POLL_INTERVAL_MS);

        return () => clearInterval(interval);
    }, [auth.user, fetchUnreadCount]);

    if (!auth.user) {
        return null;
    }

    async function handleOpenChange(isOpen: boolean) {
        setOpen(isOpen);

        if (!isOpen) {
            return;
        }

        setLoading(true);

        try {
            const { data } = await api.get<{ data: AppNotification[] }>('/notifications?per_page=8');
            setNotifications(data);
        } finally {
            setLoading(false);
        }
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
        setUnreadCount((prev) => Math.max(0, prev - 1));

        try {
            await api.patch(`/notifications/${notification.id}/read`);
        } catch {
            void fetchUnreadCount();
        }
    }

    async function markAllAsRead() {
        setNotifications((prev) => prev.map((item) => ({ ...item, read_at: item.read_at ?? new Date().toISOString() })));
        setUnreadCount(0);

        try {
            await api.patch('/notifications/read-all');
        } catch {
            void fetchUnreadCount();
        }
    }

    return (
        <DropdownMenu open={open} onOpenChange={handleOpenChange}>
            <div className="relative">
                {/* asChild + a single Button child, not a Button nested
                    inside the Trigger's own <button> — Radix's Trigger
                    renders a <button> by default, and a <button> can't
                    validly contain another <button> (it broke hydration on
                    every authenticated page, since this sits in the header). */}
                <DropdownMenuTrigger asChild>
                    <Button variant="flat" isIcon className="size-9 rounded-full">
                        <Bell className="size-5" />
                    </Button>
                </DropdownMenuTrigger>
                {unreadCount > 0 && (
                    <span className="bg-error pointer-events-none absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-medium text-white">
                        {unreadCount > 9 ? '9+' : unreadCount}
                    </span>
                )}
            </div>
            <DropdownMenuContent align="end" className="w-96 p-0">
                <div className="dark:bg-dark-800 flex items-center justify-between rounded-t-md bg-gray-100 px-4 py-3">
                    <p className="dark:text-dark-100 text-sm font-medium text-gray-800">Notifications</p>
                    {unreadCount > 0 && (
                        <button
                            type="button"
                            onClick={markAllAsRead}
                            className="text-primary-600 dark:text-primary-400 flex items-center gap-1 text-xs font-medium hover:underline"
                        >
                            <CheckCheck className="size-3.5" />
                            Mark all read
                        </button>
                    )}
                </div>

                <div className="max-h-96 overflow-y-auto">
                    {loading ? (
                        <div className="flex justify-center py-8">
                            <Spinner />
                        </div>
                    ) : notifications.length === 0 ? (
                        <p className="dark:text-dark-300 px-4 py-8 text-center text-sm text-gray-400">
                            You're all caught up.
                        </p>
                    ) : (
                        notifications.map((notification) => (
                            <button
                                key={notification.id}
                                type="button"
                                onClick={() => markAsRead(notification)}
                                className="dark:hover:bg-dark-700 flex w-full items-start gap-3 border-b border-gray-100 px-4 py-3 text-left last:border-0 hover:bg-gray-50 dark:border-dark-600"
                            >
                                <span
                                    className={`mt-1.5 size-2 shrink-0 rounded-full ${
                                        notification.read_at ? 'bg-transparent' : 'bg-primary-500'
                                    }`}
                                />
                                <div className="min-w-0 flex-1">
                                    <p className="dark:text-dark-100 truncate text-sm font-medium text-gray-800">
                                        {notification.subject ?? notification.type}
                                    </p>
                                    {notification.lines[0] && (
                                        <p className="dark:text-dark-300 mt-0.5 line-clamp-2 text-xs text-gray-500">
                                            {notification.lines[0]}
                                        </p>
                                    )}
                                    <p className="dark:text-dark-400 mt-1 text-[11px] text-gray-400">
                                        {new Date(notification.created_at).toLocaleString()}
                                    </p>
                                </div>
                                {!notification.read_at && (
                                    <Check className="text-dark-300 mt-1 size-4 shrink-0" />
                                )}
                            </button>
                        ))
                    )}
                </div>

                <Link
                    href={notificationsIndex()}
                    className="text-primary-600 dark:text-primary-400 block border-t border-gray-100 px-4 py-3 text-center text-sm font-medium hover:underline dark:border-dark-600"
                >
                    View all notifications
                </Link>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export type { AppNotification };
