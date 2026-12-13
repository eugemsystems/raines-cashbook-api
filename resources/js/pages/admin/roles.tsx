import { Head } from '@inertiajs/react';
import clsx from 'clsx';
import { Crown, Plus, ShieldCheck, Users } from 'lucide-react';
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
import { DeleteAction, PermissionsAction, RestoreAction } from '@/components/action-icon';
import { DeletedToggle } from '@/components/deleted-toggle';
import { api, ApiError } from '@/lib/api';
import { edit } from '@/routes/admin/roles';
import {
    Badge,
    Button,
    Card,
    Checkbox,
    Input,
    Spinner,
    TBody,
    THead,
    Table,
    Td,
    Th,
    Tr,
} from '@tailux/components/ui';

type Role = {
    id: number;
    name: string;
    permissions: string[];
    users_count: number | null;
    is_protected: boolean;
    deleted_at: string | null;
};

type PermissionGroups = Record<string, Record<string, string>>;

export default function Roles() {
    const [roles, setRoles] = useState<Role[]>([]);
    const [permissionGroups, setPermissionGroups] = useState<PermissionGroups>({});
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);
    const [showDeleted, setShowDeleted] = useState(false);

    const fetchAll = useCallback(async () => {
        setLoading(true);

        try {
            const [rolesResponse, permissionsResponse] = await Promise.all([
                api.get<{ data: Role[] }>(showDeleted ? '/admin/roles?trashed=only' : '/admin/roles'),
                api.get<{ data: PermissionGroups }>('/admin/permissions'),
            ]);
            setRoles(rolesResponse.data);
            setPermissionGroups(permissionsResponse.data);
        } finally {
            setLoading(false);
        }
    }, [showDeleted]);

    useEffect(() => {
        void fetchAll();
    }, [fetchAll]);

    async function handleDelete(role: Role) {
        setError(null);

        try {
            await api.delete(`/admin/roles/${role.id}`);
            await fetchAll();
        } catch (err) {
            setError(err instanceof ApiError ? err.fieldError('role') ?? err.message : 'Something went wrong.');
        }
    }

    async function handleRestore(role: Role) {
        setError(null);

        try {
            await api.post(`/admin/roles/${role.id}/restore`, undefined, { successMessage: `${role.name} restored.` });
            await fetchAll();
        } catch (err) {
            setError(err instanceof ApiError ? err.message : 'Something went wrong.');
        }
    }

    return (
        <>
            <Head title="Roles & Permissions" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">
                            Roles & Permissions
                        </h1>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Permissions are system-defined and can only be assigned, never created here.
                            Assign them to a role, or directly to a user from the Users page.
                        </p>
                    </div>
                    <CreateRoleDialog permissionGroups={permissionGroups} onCreated={fetchAll} />
                </div>

                {error && (
                    <div className="text-error dark:text-error-lighter text-sm">
                        {error}
                    </div>
                )}

                <DeletedToggle showDeleted={showDeleted} onChange={setShowDeleted} />

                {loading ? (
                    <div className="flex justify-center py-12">
                        <Spinner />
                    </div>
                ) : roles.length === 0 ? (
                    <Card className="p-8 text-center text-sm text-gray-500">
                        {showDeleted ? 'No deleted roles.' : 'No roles found.'}
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {roles.map((role) => (
                            <RoleCard
                                key={role.id}
                                role={role}
                                permissionGroups={permissionGroups}
                                onChanged={fetchAll}
                                onDelete={() => handleDelete(role)}
                                onRestore={() => handleRestore(role)}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

function RoleCard({
    role,
    permissionGroups,
    onChanged,
    onDelete,
    onRestore,
}: {
    role: Role;
    permissionGroups: PermissionGroups;
    onChanged: () => void;
    onDelete: () => void;
    onRestore: () => void;
}) {
    const [permissionsOpen, setPermissionsOpen] = useState(false);
    const trashed = role.deleted_at !== null;
    const visible = role.permissions.slice(0, 5);
    const hidden = role.permissions.length - visible.length;

    return (
        <Card
            className={clsx(
                'group relative flex overflow-hidden p-0 transition-all hover:-translate-y-0.5 hover:shadow-lg',
                trashed && 'opacity-75',
            )}
        >
            <div
                className={clsx(
                    'w-1.5 shrink-0',
                    role.is_protected
                        ? 'bg-gradient-to-b from-amber-400 to-orange-500'
                        : 'from-primary-400 to-primary-600 bg-gradient-to-b',
                )}
            />

            <div className="flex min-w-0 flex-1 flex-col p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-3">
                        <div
                            className={clsx(
                                'flex size-11 shrink-0 items-center justify-center rounded-xl',
                                role.is_protected
                                    ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
                                    : 'bg-primary-500/10 text-primary-600 dark:text-primary-400',
                            )}
                        >
                            {role.is_protected ? <Crown className="size-5" /> : <ShieldCheck className="size-5" />}
                        </div>
                        <div className="min-w-0">
                            <h3 className="dark:text-dark-50 truncate text-base font-semibold text-gray-800 capitalize">
                                {role.name}
                            </h3>
                            <p className="dark:text-dark-300 flex items-center gap-1 text-xs text-gray-500">
                                <Users className="size-3.5" />
                                {role.users_count ?? 0} {role.users_count === 1 ? 'user' : 'users'}
                            </p>
                        </div>
                    </div>

                    {role.is_protected && (
                        <Badge color="warning" variant="soft">
                            Protected
                        </Badge>
                    )}
                    {trashed && (
                        <Badge color="error" variant="soft">
                            Deleted
                        </Badge>
                    )}
                </div>

                <p className="dark:text-dark-300 mt-4 text-xs text-gray-500">
                    {role.is_protected
                        ? 'Bypasses every permission check — nothing to assign.'
                        : `${role.permissions.length} permission${role.permissions.length === 1 ? '' : 's'}`}
                </p>

                {!role.is_protected && (
                    <div className="mt-2 flex flex-1 flex-wrap content-start gap-1.5">
                        {role.permissions.length > 0 ? (
                            <>
                                {visible.map((permission) => (
                                    <span
                                        key={permission}
                                        className="dark:bg-dark-600 dark:text-dark-100 rounded-md bg-gray-100 px-2 py-0.5 font-mono text-[11px] text-gray-700"
                                    >
                                        {permission}
                                    </span>
                                ))}
                                {hidden > 0 && (
                                    <span className="text-primary-600 dark:text-primary-400 px-1 py-0.5 text-[11px] font-medium">
                                        +{hidden} more
                                    </span>
                                )}
                            </>
                        ) : (
                            <span className="text-xs text-gray-400">No permissions assigned yet</span>
                        )}
                    </div>
                )}

                <div className="dark:border-dark-500 mt-5 flex items-center justify-end gap-2 border-t border-gray-100 pt-4">
                    {trashed ? (
                        <RestoreAction label={`Restore ${role.name}`} onClick={onRestore} />
                    ) : (
                        <>
                            <PermissionsAction
                                label={`Manage permissions for ${role.name}`}
                                disabled={role.is_protected}
                                onClick={() => setPermissionsOpen(true)}
                            />
                            <DeleteAction
                                label={`Delete ${role.name}`}
                                disabled={role.is_protected}
                                onClick={onDelete}
                            />
                        </>
                    )}
                </div>
            </div>

            <RolePermissionsDialog
                role={role}
                permissionGroups={permissionGroups}
                open={permissionsOpen}
                onOpenChange={setPermissionsOpen}
                onSaved={onChanged}
            />
        </Card>
    );
}
function PermissionCheckboxGroups({
    permissionGroups,
    selected,
    onToggle,
}: {
    permissionGroups: PermissionGroups;
    selected: string[];
    onToggle: (permission: string) => void;
}) {
    return (
        <div className="max-h-96 space-y-5 overflow-y-auto pr-1">
            {Object.entries(permissionGroups).map(([group, permissions]) => (
                <div key={group}>
                    <p className="dark:text-dark-100 text-sm font-medium text-gray-800">{group}</p>
                    <div className="mt-2 flex flex-col space-y-2">
                        {Object.entries(permissions).map(([name, label]) => (
                            <Checkbox
                                key={name}
                                label={label}
                                checked={selected.includes(name)}
                                onChange={() => onToggle(name)}
                            />
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

function RolePermissionsDialog({
    role,
    permissionGroups,
    open,
    onOpenChange,
    onSaved,
}: {
    role: Role;
    permissionGroups: PermissionGroups;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSaved: () => void;
}) {
    const [selected, setSelected] = useState<string[]>(role.permissions);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (open) {
            setSelected(role.permissions);
        }
    }, [open, role.permissions]);

    function toggle(permission: string) {
        setSelected((prev) =>
            prev.includes(permission) ? prev.filter((p) => p !== permission) : [...prev, permission],
        );
    }

    async function handleSave() {
        setProcessing(true);

        try {
            await api.patch(`/admin/roles/${role.id}/permissions`, { permissions: selected });
            onOpenChange(false);
            onSaved();
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Permissions for {role.name}</DialogTitle>
                <DialogDescription>
                    Choose which existing permissions this role grants.
                </DialogDescription>

                <PermissionCheckboxGroups
                    permissionGroups={permissionGroups}
                    selected={selected}
                    onToggle={toggle}
                />

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">Cancel</Button>
                    </DialogClose>
                    <Button color="primary" disabled={processing} onClick={handleSave}>
                        {processing && <Spinner className="size-4" />}
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function CreateRoleDialog({
    permissionGroups,
    onCreated,
}: {
    permissionGroups: PermissionGroups;
    onCreated: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [name, setName] = useState('');
    const [selected, setSelected] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function toggle(permission: string) {
        setSelected((prev) =>
            prev.includes(permission) ? prev.filter((p) => p !== permission) : [...prev, permission],
        );
    }

    function reset() {
        setName('');
        setSelected([]);
        setError(null);
    }

    async function handleCreate() {
        setProcessing(true);
        setError(null);

        try {
            await api.post('/admin/roles', { name, permissions: selected });
            reset();
            setOpen(false);
            onCreated();
        } catch (err) {
            setError(err instanceof ApiError ? err.fieldError('name') ?? err.message : 'Something went wrong.');
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) {
                    reset();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button color="primary" className="gap-2">
                    <Plus className="size-4" />
                    Create role
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Create a role</DialogTitle>
                <DialogDescription>
                    Give it a name and, optionally, an initial set of permissions — more can be
                    added later.
                </DialogDescription>

                <div className="space-y-4">
                    <Input
                        label="Name"
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        error={error}
                    />

                    <PermissionCheckboxGroups
                        permissionGroups={permissionGroups}
                        selected={selected}
                        onToggle={toggle}
                    />
                </div>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outlined">Cancel</Button>
                    </DialogClose>
                    <Button color="primary" disabled={processing || !name.trim()} onClick={handleCreate}>
                        {processing && <Spinner className="size-4" />}
                        Create role
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

Roles.layout = {
    breadcrumbs: [
        {
            title: 'Roles & Permissions',
            href: edit(),
        },
    ],
};
