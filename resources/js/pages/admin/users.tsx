import { ActionIconLink, RestoreAction } from '@/components/action-icon';
import { DataTable } from '@/components/data-table';
import type { BulkAction, DataTableColumn, ServerQuery } from '@/components/data-table';
import { DeletedToggle } from '@/components/deleted-toggle';
import { useRoleOptions } from '@/hooks/use-role-options';
import { userCan } from '@/lib/permissions';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Clock, Eye, Fingerprint, KeyRound, LogOut, MailCheck, PauseCircle, Plus, ShieldCheck, ShieldOff, Trash2, UserCog } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { api, ApiError } from '@/lib/api';
import { dashboard } from '@/routes';
import { create as createUser, edit, show } from '@/routes/admin/users';
import {
    Avatar,
    Badge,
    Button,
    Card,
    Checkbox,
    Input,
    Select,
    Spinner,
    TBody,
    THead,
    Table,
    Td,
    Th,
    Tr,
} from '@tailux/components/ui';

export type AdminUser = {
    id: number;
    ulid: string;
    name: string;
    email: string;
    phone: string | null;
    job_title: string | null;
    bio: string | null;
    avatar_url: string | null;
    status: 'pending_verification' | 'active' | 'suspended' | 'blocked' | 'deactivated';
    email_verified_at: string | null;
    two_factor_enabled: boolean;
    roles: string[];
    permissions: string[];
    created_at: string;
    deleted_at: string | null;
};

export type PermissionGroups = Record<string, Record<string, string>>;

type Paginated<T> = {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
};

type BulkResult = {
    succeeded: number[];
    failed: { id: number; reason: string }[];
};

export const statusColor: Record<AdminUser['status'], 'success' | 'info' | 'warning' | 'error' | 'neutral'> = {
    active: 'success',
    pending_verification: 'info',
    suspended: 'warning',
    blocked: 'error',
    deactivated: 'neutral',
};

const STATUS_FILTER = Object.keys(statusColor).map((status) => ({
    value: status,
    label: status.replace('_', ' '),
}));

export default function AdminUsers() {
    const { auth } = usePage().props;
    const can = (permission: string) => userCan(auth.user, permission);
    const roleOptions = useRoleOptions();
    const ROLE_FILTER = roleOptions.map((role) => ({ value: role, label: role }));

    const [users, setUsers] = useState<AdminUser[]>([]);
    const [total, setTotal] = useState(0);
    const [loading, setLoading] = useState(true);
    const [query, setQuery] = useState<ServerQuery | null>(null);
    const [showDeleted, setShowDeleted] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const fetchUsers = useCallback(async () => {
        if (!query) {
            return;
        }

        setLoading(true);

        try {
            const params = new URLSearchParams({ page: String(query.page), per_page: String(query.pageSize) });

            if (query.search) {
                params.set('search', query.search);
            }

            for (const [key, value] of Object.entries(query.filters)) {
                params.set(key, value);
            }

            if (showDeleted) {
                params.set('trashed', 'only');
            }

            const { data, meta } = await api.get<Paginated<AdminUser>>(`/admin/users?${params}`);
            setUsers(data);
            setTotal(meta.total);
        } finally {
            setLoading(false);
        }
    }, [query, showDeleted]);

    useEffect(() => {
        void fetchUsers();
    }, [fetchUsers]);

    async function runBulk(path: string, rows: AdminUser[], successMessage: string) {
        setError(null);

        try {
            const { data } = await api.post<{ data: BulkResult }>(
                path,
                { user_ids: rows.map((user) => user.id) },
                { successMessage },
            );

            if (data.failed.length > 0) {
                setError(`${data.failed.length} of ${rows.length} user(s) were skipped: ${data.failed.map((f) => f.reason).join(' ')}`);
            }
        } catch (err) {
            if (err instanceof ApiError && err.status === 423) {
                setError('Your admin session needs a fresh password confirmation — reload the page and try again.');
            } else if (!(err instanceof ApiError)) {
                throw err;
            }
        }

        await fetchUsers();
    }

    async function restore(user: AdminUser) {
        try {
            await api.post(`/admin/users/${user.id}/restore`, undefined, { successMessage: `${user.name} restored.` });
        } catch (err) {
            if (!(err instanceof ApiError)) {
                throw err;
            }
        }

        await fetchUsers();
    }

    const columns: DataTableColumn<AdminUser>[] = [
        {
            id: 'user',
            header: 'User',
            locked: true,
            accessor: (user) => `${user.name} ${user.email}`,
            cell: (user) => (
                <div className="flex items-center gap-3">
                    <Avatar size={9} src={user.avatar_url} name={user.name} initialColor="auto" />
                    <div className="min-w-0">
                        <Link
                            href={show(user.ulid)}
                            className="dark:text-dark-100 hover:text-primary-600 block truncate text-sm font-medium text-gray-800"
                        >
                            {user.name}
                        </Link>
                        <p className="dark:text-dark-300 truncate text-xs text-gray-400">{user.email}</p>
                    </div>
                </div>
            ),
        },
        {
            id: 'status',
            header: 'Status',
            accessor: (user) => user.status,
            filter: { type: 'select', options: STATUS_FILTER, serverKey: 'status' },
            cell: (user) => (
                <Badge color={statusColor[user.status]} variant="soft">
                    {user.status.replace('_', ' ')}
                </Badge>
            ),
        },
        {
            id: 'roles',
            header: 'Roles',
            accessor: (user) => user.roles.join(' '),
            filter: { type: 'select', options: ROLE_FILTER, serverKey: 'role' },
            cell: (user) => (
                <div className="flex flex-wrap gap-1">
                    {user.roles.length > 0 ? (
                        user.roles.map((role) => (
                            <Badge key={role} variant="outlined" className="capitalize">
                                {role}
                            </Badge>
                        ))
                    ) : (
                        <span className="text-xs text-gray-400">None</span>
                    )}
                </div>
            ),
        },
        {
            id: 'two_factor',
            header: '2FA',
            accessor: (user) => (user.two_factor_enabled ? 'Enabled' : 'Off'),
            filter: { type: 'select', options: [{ value: 'Enabled', label: 'Enabled' }, { value: 'Off', label: 'Off' }] },
            cell: (user) =>
                user.two_factor_enabled ? (
                    <Badge color="success" variant="soft">
                        Enabled
                    </Badge>
                ) : (
                    <span className="text-xs text-gray-400">Off</span>
                ),
        },
        {
            id: 'phone',
            header: 'Phone',
            defaultHidden: true,
            accessor: (user) => user.phone ?? '',
            cell: (user) => <span className="text-sm">{user.phone ?? '—'}</span>,
        },
        {
            id: 'job_title',
            header: 'Job title',
            defaultHidden: true,
            accessor: (user) => user.job_title ?? '',
            cell: (user) => <span className="text-sm">{user.job_title ?? '—'}</span>,
        },
        {
            id: 'created_at',
            header: 'Joined',
            defaultHidden: true,
            accessor: (user) => user.created_at,
            cell: (user) => (
                <span className="dark:text-dark-300 text-xs whitespace-nowrap text-gray-500">
                    {new Date(user.created_at).toLocaleDateString()}
                </span>
            ),
        },
        {
            id: 'actions',
            header: '',
            locked: true,
            className: 'py-3 text-right',
            cell: (user) =>
                showDeleted ? (
                    can('core.users.delete') && <RestoreAction label={`Restore ${user.name}`} onClick={() => restore(user)} />
                ) : (
                    <ActionIconLink icon={Eye} tone="info" label={`View ${user.name}`} href={show(user.ulid)} />
                ),
        },
    ];

    const bulkActions: BulkAction<AdminUser>[] = showDeleted
        ? []
        : [
              {
                  key: 'suspend',
                  label: 'Suspend',
                  icon: PauseCircle,
                  visible: !!auth.user?.can_moderate_users,
                  confirm: {
                      title: 'Suspend the selected users?',
                      description: (rows) => `${rows.length} account(s) won't be able to sign in until reactivated.`,
                      confirmLabel: 'Suspend',
                  },
                  run: (rows) => runBulk('/admin/users/bulk-suspend', rows, 'Users suspended.'),
              },
              {
                  key: 'reactivate',
                  label: 'Reactivate',
                  icon: ShieldCheck,
                  visible: !!auth.user?.can_moderate_users,
                  run: (rows) => runBulk('/admin/users/bulk-reactivate', rows, 'Users reactivated.'),
              },
              {
                  key: 'delete',
                  label: 'Delete',
                  icon: Trash2,
                  tone: 'danger',
                  visible: can('core.users.delete'),
                  confirm: {
                      title: 'Delete the selected users?',
                      description: (rows) =>
                          `${rows.length} account(s) are deactivated and signed out immediately, then permanently removed after the grace period. You can restore them from the Deleted view until then.`,
                      confirmLabel: 'Delete users',
                  },
                  run: (rows) => runBulk('/admin/users/bulk-delete', rows, 'Users deleted.'),
              },
          ];

    return (
        <>
            <Head title="Users" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Users</h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Manage every account on the platform.</p>
                    </div>
                    {can('core.users.create') && (
                        <Link href={createUser()}>
                            <Button color="primary" className="gap-2">
                                <Plus className="size-4" />
                                Add user
                            </Button>
                        </Link>
                    )}
                </div>

                {error && <div className="text-error dark:text-error-lighter text-sm">{error}</div>}

                <DataTable
                    id="admin-users"
                    columns={columns}
                    data={users}
                    rowKey={(user) => user.id}
                    loading={loading}
                    searchPlaceholder="Search by name or email…"
                    emptyMessage={showDeleted ? 'No deleted users.' : 'No users found.'}
                    bulkActions={bulkActions}
                    isRowSelectable={(user) => user.id !== auth.user?.id}
                    resetKey={showDeleted}
                    toolbar={<DeletedToggle showDeleted={showDeleted} onChange={setShowDeleted} />}
                    server={{ total, onQueryChange: setQuery }}
                />
            </div>
        </>
    );
}
export function ImpersonateDialog({
    user,
    open,
    onOpenChange,
}: {
    user: AdminUser;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [reason, setReason] = useState('');
    const [mode, setMode] = useState<'full' | 'read_only'>('full');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    async function handleStart() {
        setProcessing(true);
        setError(null);

        try {
            await api.post(`/auth/impersonate/${user.id}`, { reason, mode });
            router.visit(dashboard());
        } catch (err) {
            setError(err instanceof ApiError ? err.fieldError('reason') ?? err.message : 'Something went wrong.');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                onOpenChange(next);
                if (!next) {
                    setReason('');
                    setMode('full');
                    setError(null);
                }
            }}
        >
            <DialogContent>
                <DialogTitle>Impersonate {user.name}</DialogTitle>
                <DialogDescription>
                    You&apos;ll see the app exactly as they do. A reason is required and recorded in the
                    audit log.
                </DialogDescription>

                <div className="space-y-4">
                    <Input
                        label="Reason"
                        placeholder="e.g. Investigating a support ticket"
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        error={error}
                    />
                    <Select
                        label="Mode"
                        data={[
                            { value: 'full', label: 'Full access' },
                            { value: 'read_only', label: 'Read-only' },
                        ]}
                        value={mode}
                        onChange={(e) => setMode(e.target.value as 'full' | 'read_only')}
                    />
                </div>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">Cancel</Button>
                    </DialogClose>
                    <Button color="primary" disabled={processing || !reason.trim()} onClick={handleStart}>
                        {processing && <Spinner className="size-4" />}
                        Start impersonating
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function ElevateDialog({
    user,
    open,
    onOpenChange,
}: {
    user: AdminUser;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [role, setRole] = useState('');
    const [reason, setReason] = useState('');
    const [minutes, setMinutes] = useState('30');
    const roleOptions = useRoleOptions().filter((name) => name !== 'super-admin');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [expiresAt, setExpiresAt] = useState<string | null>(null);

    async function handleGrant() {
        setProcessing(true);
        setError(null);

        try {
            const { data } = await api.post<{ data: { expires_at: string } }>(
                `/admin/users/${user.id}/elevate`,
                { role, reason, minutes: Number(minutes) },
            );
            setExpiresAt(data.expires_at);
        } catch (err) {
            setError(err instanceof ApiError ? err.fieldError('role') ?? err.fieldError('reason') ?? err.fieldError('minutes') ?? err.message : 'Something went wrong.');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                onOpenChange(next);
                if (!next) {
                    setRole('');
                    setReason('');
                    setMinutes('30');
                    setError(null);
                    setExpiresAt(null);
                }
            }}
        >
            <DialogContent>
                <DialogTitle>Grant {user.name} temporary access</DialogTitle>
                <DialogDescription>
                    Temporarily lends the permissions of one role — nothing beyond it — without a
                    permanent role change. It expires on its own, or you can revoke it early from Elevated Access.
                </DialogDescription>

                {expiresAt ? (
                    <p className="text-success dark:text-success-lighter text-sm">
                        Granted — expires {new Date(expiresAt).toLocaleString()}.
                    </p>
                ) : (
                    <div className="space-y-4">
                        <Select
                            label="Role to lend"
                            data={[{ value: '', label: 'Choose a role…' }, ...roleOptions.map((name) => ({ value: name, label: name }))]}
                            value={role}
                            onChange={(e) => setRole(e.target.value)}
                        />
                        <Input
                            label="Reason"
                            placeholder="e.g. Covering an incident while the on-call admin is offline"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            error={error}
                        />
                        <Select
                            label="Duration"
                            data={[
                                { value: '15', label: '15 minutes' },
                                { value: '30', label: '30 minutes' },
                                { value: '60', label: '1 hour' },
                                { value: '240', label: '4 hours' },
                                { value: '480', label: '8 hours' },
                            ]}
                            value={minutes}
                            onChange={(e) => setMinutes(e.target.value)}
                        />
                    </div>
                )}

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">{expiresAt ? 'Close' : 'Cancel'}</Button>
                    </DialogClose>
                    {!expiresAt && (
                        <Button color="primary" disabled={processing || !role || !reason.trim()} onClick={handleGrant}>
                            {processing && <Spinner className="size-4" />}
                            Grant access
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function RolesDialog({
    user,
    open,
    onOpenChange,
    onSaved,
}: {
    user: AdminUser;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: (roles: string[]) => void;
}) {
    const [roles, setRoles] = useState<string[]>(user.roles);
    const ROLES = useRoleOptions();

    useEffect(() => {
        if (open) {
            setRoles(user.roles);
        }
    }, [open, user.roles]);

    function toggle(role: string) {
        setRoles((prev) =>
            prev.includes(role) ? prev.filter((r) => r !== role) : [...prev, role],
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Roles for {user.name}</DialogTitle>
                <DialogDescription>
                    Choose which roles this user should have.
                </DialogDescription>

                <div className="flex flex-col space-y-2">
                    {ROLES.map((role) => (
                        <Checkbox
                            key={role}
                            label={<span className="capitalize">{role}</span>}
                            checked={roles.includes(role)}
                            onChange={() => toggle(role)}
                        />
                    ))}
                </div>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">Cancel</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button color="primary" onClick={() => onSaved(roles)}>
                            Save
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export function DirectPermissionsDialog({
    user,
    permissionGroups,
    open,
    onOpenChange,
    onSaved,
}: {
    user: AdminUser;
    permissionGroups: PermissionGroups;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: (permissions: string[]) => void;
}) {
    const [permissions, setPermissions] = useState<string[]>(user.permissions);

    useEffect(() => {
        if (open) {
            setPermissions(user.permissions);
        }
    }, [open, user.permissions]);

    function toggle(permission: string) {
        setPermissions((prev) =>
            prev.includes(permission) ? prev.filter((p) => p !== permission) : [...prev, permission],
        );
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Direct permissions for {user.name}</DialogTitle>
                <DialogDescription>
                    On top of whatever their roles already grant — anyone with the ability to
                    manage roles can grant any of these directly.
                </DialogDescription>

                <div className="max-h-96 space-y-5 overflow-y-auto pr-1">
                    {Object.entries(permissionGroups).map(([group, groupPermissions]) => (
                        <div key={group}>
                            <p className="dark:text-dark-100 text-sm font-medium text-gray-800">
                                {group}
                            </p>
                            <div className="mt-2 flex flex-col space-y-2">
                                {Object.entries(groupPermissions).map(([name, label]) => (
                                    <Checkbox
                                        key={name}
                                        label={label}
                                        checked={permissions.includes(name)}
                                        onChange={() => toggle(name)}
                                    />
                                ))}
                            </div>
                        </div>
                    ))}
                </div>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">Cancel</Button>
                    </DialogClose>
                    <DialogClose asChild>
                        <Button color="primary" onClick={() => onSaved(permissions)}>
                            Save
                        </Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

AdminUsers.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: edit(),
        },
    ],
};
