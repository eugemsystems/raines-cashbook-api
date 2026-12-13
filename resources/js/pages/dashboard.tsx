import { Head, Link, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import clsx from 'clsx';
import { Bell, Clock, KeyRound, Network, ScrollText, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { dashboard } from '@/routes';
import { edit as editAdminUsers } from '@/routes/admin/users';
import { edit as editAuditLog } from '@/routes/admin/audit-log';
import { edit as editElevations } from '@/routes/admin/elevations';
import { edit as editIpAllowlist } from '@/routes/admin/ip-allowlist';
import { edit as editRoles } from '@/routes/admin/roles';
import { edit as editSecurity } from '@/routes/security';
import { index as notificationsIndex } from '@/routes/notifications';
import { api } from '@/lib/api';
import { Badge, Card, Circlebar, Spinner } from '@tailux/components/ui';

type AdminStats = {
    total_users: number;
    by_status: Record<string, number>;
    email_verified_percentage: number;
    two_factor_percentage: number;
    signup_trend: { date: string; count: number }[];
    roles_count?: number;
    active_elevations_count?: number;
    audit_events_last_24h?: number;
    ip_allowlist_count?: number;
};

const statusLabels: Record<string, string> = {
    active: 'Active',
    pending_verification: 'Pending verification',
    suspended: 'Suspended',
    blocked: 'Blocked',
    deactivated: 'Deactivated',
};

// Same identity mapping as the Users table (admin/users.tsx) — status
// colors are reserved and consistent app-wide, never reused for anything
// else and never repainted when the set of visible statuses changes.
const statusFill: Record<string, string> = {
    active: 'bg-success',
    pending_verification: 'bg-info',
    suspended: 'bg-warning',
    blocked: 'bg-error',
    deactivated: 'bg-gray-300 dark:bg-dark-500',
};

export default function Dashboard() {
    const { auth } = usePage().props;
    const [sessionCount, setSessionCount] = useState<number | null>(null);
    const [unreadCount, setUnreadCount] = useState<number | null>(null);
    const [stats, setStats] = useState<AdminStats | null>(null);
    const [statsLoading, setStatsLoading] = useState(auth.user?.can_view_dashboard_overview ?? false);

    useEffect(() => {
        void (async () => {
            const { data } = await api.get<{ data: unknown[] }>('/sessions');
            setSessionCount(data.length);
        })();

        void (async () => {
            const { count } = await api.get<{ count: number }>('/notifications/unread-count');
            setUnreadCount(count);
        })();
    }, []);

    useEffect(() => {
        if (!auth.user?.can_view_dashboard_overview) {
            return;
        }

        void (async () => {
            try {
                const { data } = await api.get<{ data: AdminStats }>('/admin/dashboard-stats');
                setStats(data);
            } finally {
                setStatsLoading(false);
            }
        })();
    }, [auth.user?.can_view_dashboard_overview]);

    return (
        <>
            <Head title="Dashboard" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">
                        Welcome back, {auth.user?.name}
                    </h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        Here&apos;s what&apos;s happening with your account.
                    </p>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="p-5">
                        <p className="dark:text-dark-300 text-xs tracking-wide text-gray-500 uppercase">
                            Email
                        </p>
                        <div className="mt-2">
                            {auth.user?.email_verified_at ? (
                                <Badge color="success" variant="soft">Verified</Badge>
                            ) : (
                                <Badge color="warning" variant="soft">Unverified</Badge>
                            )}
                        </div>
                    </Card>

                    <Card className="p-5">
                        <p className="dark:text-dark-300 text-xs tracking-wide text-gray-500 uppercase">
                            Two-factor authentication
                        </p>
                        <div className="mt-2">
                            {auth.user?.two_factor_enabled ? (
                                <Badge color="success" variant="soft">Enabled</Badge>
                            ) : (
                                <Badge color="neutral" variant="soft">Off</Badge>
                            )}
                        </div>
                        <Link
                            href={editSecurity()}
                            className="text-primary-600 dark:text-primary-400 mt-2 inline-block text-xs font-medium hover:underline"
                        >
                            Manage security →
                        </Link>
                    </Card>

                    <Card className="p-5">
                        <p className="dark:text-dark-300 text-xs tracking-wide text-gray-500 uppercase">
                            Active sessions
                        </p>
                        <p className="dark:text-dark-100 mt-2 text-2xl font-semibold text-gray-800">
                            {sessionCount ?? <Spinner className="size-5" />}
                        </p>
                    </Card>

                    <Card className="p-5">
                        <p className="dark:text-dark-300 text-xs tracking-wide text-gray-500 uppercase">
                            Notifications
                        </p>
                        <p className="dark:text-dark-100 mt-2 text-2xl font-semibold text-gray-800">
                            {unreadCount ?? <Spinner className="size-5" />}
                        </p>
                        <Link
                            href={notificationsIndex()}
                            className="text-primary-600 dark:text-primary-400 mt-2 inline-block text-xs font-medium hover:underline"
                        >
                            View all →
                        </Link>
                    </Card>
                </div>

                {auth.user?.can_view_dashboard_overview && (
                    <>
                        <div className="flex items-center justify-between">
                            <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">
                                System overview
                            </h2>
                            {auth.user?.can_view_users && (
                                <Link
                                    href={editAdminUsers()}
                                    className="text-primary-600 dark:text-primary-400 text-sm font-medium hover:underline"
                                >
                                    Manage users →
                                </Link>
                            )}
                        </div>

                        {statsLoading ? (
                            <Card className="flex justify-center p-5 py-12">
                                <Spinner />
                            </Card>
                        ) : stats ? (
                            <>
                                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
                                    <StatTile icon={Users} label="Total users" value={stats.total_users} />
                                    {stats.roles_count !== undefined && (
                                        <StatTile icon={KeyRound} label="Roles" value={stats.roles_count} href={editRoles()} />
                                    )}
                                    {stats.active_elevations_count !== undefined && (
                                        <StatTile icon={Clock} label="Active elevations" value={stats.active_elevations_count} href={editElevations()} />
                                    )}
                                    {stats.audit_events_last_24h !== undefined && (
                                        <StatTile icon={ScrollText} label="Audit events (24h)" value={stats.audit_events_last_24h} href={editAuditLog()} />
                                    )}
                                    {stats.ip_allowlist_count !== undefined && (
                                        <StatTile icon={Network} label="IP allowlist entries" value={stats.ip_allowlist_count} href={editIpAllowlist()} />
                                    )}
                                </div>

                                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                                    <Card className="p-5 lg:col-span-2">
                                        <h3 className="dark:text-dark-100 text-sm font-semibold text-gray-800">
                                            User status
                                        </h3>

                                        <div className="mt-5 flex h-3 gap-0.5 overflow-hidden rounded-full">
                                            {Object.entries(stats.by_status)
                                                .filter(([, count]) => count > 0)
                                                .map(([status, count]) => (
                                                    <div
                                                        key={status}
                                                        className={clsx('h-full first:rounded-l-full last:rounded-r-full', statusFill[status])}
                                                        style={{ flexGrow: count }}
                                                        title={`${statusLabels[status] ?? status}: ${count}`}
                                                    />
                                                ))}
                                        </div>

                                        <div className="mt-4 flex flex-wrap gap-x-5 gap-y-2">
                                            {Object.entries(stats.by_status).map(([status, count]) => (
                                                <div key={status} className="flex items-center gap-1.5 text-sm">
                                                    <span className={clsx('size-2 shrink-0 rounded-full', statusFill[status])} />
                                                    <span className="dark:text-dark-300 text-gray-500">
                                                        {statusLabels[status] ?? status}
                                                    </span>
                                                    <span className="dark:text-dark-100 font-medium text-gray-800">
                                                        {count}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </Card>

                                    <Card className="flex items-center justify-around p-5">
                                        <GaugeStat label="Email verified" value={stats.email_verified_percentage} />
                                        <GaugeStat label="2FA adoption" value={stats.two_factor_percentage} />
                                    </Card>
                                </div>

                                <Card className="p-5">
                                    <h3 className="dark:text-dark-100 text-sm font-semibold text-gray-800">
                                        New signups, last 14 days
                                    </h3>
                                    <SignupTrend trend={stats.signup_trend} />
                                </Card>
                            </>
                        ) : null}
                    </>
                )}
            </div>
        </>
    );
}

function StatTile({
    icon: Icon,
    label,
    value,
    href,
}: {
    icon: typeof Users;
    label: string;
    value: number;
    href?: InertiaLinkProps['href'];
}) {
    const content = (
        <>
            <div className="dark:bg-dark-600 flex size-9 items-center justify-center rounded-lg bg-gray-100">
                <Icon className="dark:text-dark-200 size-4.5 text-gray-600" />
            </div>
            <p className="dark:text-dark-100 mt-3 text-xl font-semibold text-gray-800">
                {value}
            </p>
            <p className="dark:text-dark-300 text-xs text-gray-500">{label}</p>
        </>
    );

    if (href) {
        return (
            <Link href={href} className="block">
                <Card className="hover:bg-gray-50 dark:hover:bg-dark-700 p-5 transition-colors">{content}</Card>
            </Link>
        );
    }

    return <Card className="p-5">{content}</Card>;
}

function GaugeStat({ label, value }: { label: string; value: number }) {
    const color = value >= 75 ? 'success' : value >= 40 ? 'warning' : 'error';

    return (
        <div className="flex flex-col items-center gap-2">
            <Circlebar value={value} size={22} strokeWidth={7} color={color} variant="soft">
                <span className="dark:text-dark-100 text-sm font-semibold text-gray-800">
                    {value}%
                </span>
            </Circlebar>
            <p className="dark:text-dark-300 text-xs text-gray-500">{label}</p>
        </div>
    );
}

function SignupTrend({ trend }: { trend: { date: string; count: number }[] }) {
    const max = Math.max(1, ...trend.map((day) => day.count));

    return (
        <div className="mt-5 flex h-24 items-end gap-1.5">
            {trend.map((day) => (
                <div key={day.date} className="flex flex-1 flex-col items-center gap-1.5" title={`${day.date}: ${day.count}`}>
                    <div className="flex h-20 w-full items-end">
                        <div
                            className="bg-primary-500 dark:bg-primary-400 w-full rounded-t"
                            style={{ height: `${Math.max(4, (day.count / max) * 100)}%` }}
                        />
                    </div>
                    <span className="dark:text-dark-400 text-[10px] text-gray-400">
                        {new Date(day.date).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }).replace(' ', '')}
                    </span>
                </div>
            ))}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
