import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArchiveRestore,
    ArrowLeft,
    Pencil,
    Download,
    Ban,
    Clock,
    Eye,
    Fingerprint,
    KeyRound,
    LockKeyhole,
    LogOut,
    MailCheck,
    PauseCircle,
    ShieldOff,
    Trash2,
    UserCog,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { ActionIcon } from '@/components/action-icon';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { SetPasswordDialog } from '@/components/set-password-dialog';
import type { ActionTone } from '@/components/action-icon';
import { toast } from 'sonner';
import { api, ApiError } from '@/lib/api';
import { userCan } from '@/lib/permissions';
import { edit as usersIndex, show } from '@/routes/admin/users';
import { dashboard } from '@/routes';
import {
    Avatar,
    Badge,
    Button,
    Card,
    Input,
    Spinner,
    Textarea,
} from '@tailux/components/ui';
import {
    DirectPermissionsDialog,
    ElevateDialog,
    ImpersonateDialog,
    RolesDialog,
    statusColor,
} from '@/pages/admin/users';
import type { AdminUser, PermissionGroups } from '@/pages/admin/users';

type Action = {
    key: string;
    label: string;
    description: string;
    icon: LucideIcon;
    tone: ActionTone;
    visible: boolean;
    disabled?: boolean;
    /** Direct actions ask for confirmation first, then run `perform`. */
    confirm?: { title: string; description: string; confirmLabel: string };
    perform?: () => Promise<unknown>;
    /** Actions that already have their own dialog just open it. */
    open?: () => void;
};

export default function UserShow({ userId }: { userId: number }) {
    const { auth } = usePage().props;
    const can = (permission: string) => userCan(auth.user, permission);

    const [user, setUser] = useState<AdminUser | null>(null);
    const [loading, setLoading] = useState(true);
    const [permissionGroups, setPermissionGroups] = useState<PermissionGroups>({});

    const [rolesOpen, setRolesOpen] = useState(false);
    const [permissionsOpen, setPermissionsOpen] = useState(false);
    const [impersonateOpen, setImpersonateOpen] = useState(false);
    const [elevateOpen, setElevateOpen] = useState(false);
    const [passwordOpen, setPasswordOpen] = useState(false);
    const [pending, setPending] = useState<Action | null>(null);
    const [busy, setBusy] = useState(false);

    const fetchUser = useCallback(async () => {
        try {
            const { data } = await api.get<{ data: AdminUser }>(`/admin/users/${userId}`);
            setUser(data);
        } finally {
            setLoading(false);
        }
    }, [userId]);

    useEffect(() => {
        void fetchUser();
    }, [fetchUser]);

    useEffect(() => {
        if (!can('core.roles.manage')) {
            return;
        }

        void (async () => {
            const { data } = await api.get<{ data: PermissionGroups }>('/admin/permissions');
            setPermissionGroups(data);
        })();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [auth.user]);

    /** Runs a mutating call, then reloads the user. Failures toast via the api client. */
    async function run(call: () => Promise<unknown>) {
        setBusy(true);

        try {
            await call();
            await fetchUser();
        } catch (error) {
            if (!(error instanceof ApiError)) {
                throw error;
            }
        } finally {
            setBusy(false);
        }
    }

    if (loading || !user) {
        return (
            <div className="flex justify-center py-16">
                <Spinner />
            </div>
        );
    }

    const isSelf = auth.user?.id === user.id;
    const isDeleted = user.deleted_at !== null;
    const isFullAdmin = user.roles.includes('super-admin');
    const url = `/admin/users/${user.id}`;

    const reactivating = user.status === 'suspended' || user.status === 'blocked';

    const actions: Action[] = [
        {
            key: 'edit',
            tone: 'primary',
            label: 'Edit user',
            description: 'Change their name, email, phone, job title and bio.',
            icon: Pencil,
            visible: can('core.users.update') && !isDeleted,
            open: () => {
                const card = document.getElementById('profile-card');
                card?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                card?.querySelector<HTMLInputElement>('input:not([disabled])')?.focus({ preventScroll: true });
            },
        },
        {
            key: 'reset-password',
            tone: 'warning',
            label: 'Send password reset',
            description: 'Emails them a link to choose a new password.',
            icon: KeyRound,
            visible: can('core.users.moderate') && !isDeleted,
            confirm: {
                title: 'Send a password reset?',
                description: `${user.name} will be emailed a link at ${user.email} to choose a new password.`,
                confirmLabel: 'Send reset link',
            },
            perform: () => api.post(`${url}/reset-password`, undefined, { successMessage: `Password reset link sent to ${user.email}.` }),
        },
        {
            key: 'set-password',
            tone: 'rose',
            label: 'Set password',
            description: 'Choose their new password yourself — they are signed out everywhere.',
            icon: LockKeyhole,
            visible: can('core.users.set_password') && !isDeleted,
            disabled: isSelf,
            open: () => setPasswordOpen(true),
        },
        {
            key: 'verify-email',
            tone: 'success',
            label: 'Mark email as verified',
            description: 'Verifies the address immediately — no email is sent.',
            icon: MailCheck,
            visible: can('core.users.moderate') && !isDeleted && !user.email_verified_at,
            confirm: {
                title: 'Mark this email as verified?',
                description: `${user.email} will count as verified right away, without ${user.name} clicking a link.`,
                confirmLabel: 'Mark as verified',
            },
            perform: () => api.post(`${url}/verify-email`, undefined, { successMessage: 'Email marked as verified.' }),
        },
        {
            key: 'revoke-sessions',
            tone: 'orange',
            label: 'Revoke all sessions',
            description: 'Signs them out of every device and revokes API tokens.',
            icon: LogOut,
            visible: can('core.users.moderate') && !isDeleted,
            confirm: {
                title: 'Revoke all sessions?',
                description: `${user.name} will be signed out of every device and all their API tokens stop working.`,
                confirmLabel: 'Revoke sessions',
            },
            perform: () => api.post(`${url}/sessions/revoke`, undefined, { successMessage: 'All sessions revoked.' }),
        },
        {
            key: 'suspend',
            tone: 'purple',
            label: reactivating ? 'Reactivate account' : 'Suspend account',
            description: reactivating ? 'Lets them sign in again.' : 'Blocks new sign-ins; existing sessions keep working.',
            icon: PauseCircle,
            visible: can('core.users.moderate') && !isDeleted,
            disabled: isSelf,
            confirm: {
                title: reactivating ? 'Reactivate this account?' : 'Suspend this account?',
                description: reactivating
                    ? `${user.name} will be able to sign in again.`
                    : `${user.name} won't be able to sign in until you reactivate the account.`,
                confirmLabel: reactivating ? 'Reactivate' : 'Suspend',
            },
            perform: () =>
                reactivating
                    ? api.post(`${url}/reactivate`, undefined, { successMessage: 'Account reactivated.' })
                    : api.post(`${url}/suspend`, undefined, { successMessage: 'Account suspended.' }),
        },
        {
            key: 'block',
            tone: 'danger',
            label: 'Block account',
            description: 'Hard lockout — signs them out everywhere immediately.',
            icon: Ban,
            visible: can('core.users.block') && !isDeleted && user.status !== 'blocked',
            disabled: isSelf,
            confirm: {
                title: 'Block this account?',
                description: `${user.name} is signed out everywhere immediately and locked out until the account is reactivated.`,
                confirmLabel: 'Block account',
            },
            perform: () => api.post(`${url}/block`, undefined, { successMessage: 'Account blocked.' }),
        },
        {
            key: 'disable-2fa',
            tone: 'pink',
            label: 'Disable two-factor',
            description: 'Removes their second factor (e.g. after losing a device).',
            icon: ShieldOff,
            visible: can('core.users.disable_2fa') && !isDeleted && user.two_factor_enabled,
            disabled: isSelf,
            confirm: {
                title: 'Disable two-factor authentication?',
                description: `${user.name}'s account will be protected by a password alone until they set two-factor up again.`,
                confirmLabel: 'Disable two-factor',
            },
            perform: () => api.delete(`${url}/two-factor`, { successMessage: 'Two-factor disabled.' }),
        },
        {
            key: 'roles',
            tone: 'indigo',
            label: 'Manage roles',
            description: 'Change which roles this user holds.',
            icon: UserCog,
            visible: can('core.users.manage_roles') && !isDeleted,
            open: () => setRolesOpen(true),
        },
        {
            key: 'permissions',
            tone: 'teal',
            label: 'Direct permissions',
            description: 'Grant permissions to this user on top of their roles.',
            icon: Fingerprint,
            visible: can('core.roles.manage') && !isDeleted,
            open: () => setPermissionsOpen(true),
        },
        {
            key: 'elevate',
            tone: 'info',
            label: 'Grant temporary access',
            description: 'Time-boxed elevated access with a recorded reason.',
            icon: Clock,
            visible: can('core.users.elevate') && !isDeleted && !isFullAdmin,
            disabled: isSelf,
            open: () => setElevateOpen(true),
        },
        {
            key: 'impersonate',
            tone: 'primary',
            label: 'Impersonate',
            description: 'See the app as this user, with a recorded reason.',
            icon: Eye,
            visible: can('core.users.impersonate') && !isDeleted,
            disabled: isSelf,
            open: () => setImpersonateOpen(true),
        },
        {
            key: 'export',
            tone: 'cyan',
            label: 'Download data',
            description: 'A JSON copy of everything the app holds about this user (never secrets).',
            icon: Download,
            visible: can('core.users.export'),
            confirm: {
                title: 'Download this user\u2019s data?',
                description: `You'll download a copy of everything stored about ${user.name} — profile, roles, sessions and activity history. The download is recorded in the audit log.`,
                confirmLabel: 'Download data',
            },
            perform: async () => {
                const { data } = await api.get<{ data: unknown }>(`${url}/export`);
                const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
                const link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                link.download = `user-${user.ulid}-data.json`;
                link.click();
                URL.revokeObjectURL(link.href);
                toast.success('Data downloaded.');
            },
        },
        {
            key: 'restore',
            tone: 'success',
            label: 'Restore account',
            description: 'Brings the deleted account back as active.',
            icon: ArchiveRestore,
            visible: can('core.users.delete') && isDeleted,
            confirm: {
                title: 'Restore this account?',
                description: `${user.name}'s account comes back as active and they can sign in again.`,
                confirmLabel: 'Restore account',
            },
            perform: () => api.post(`${url}/restore`, undefined, { successMessage: 'Account restored.' }),
        },
        {
            key: 'delete',
            tone: 'danger',
            label: 'Delete account',
            description: 'Deactivates and signs them out; recoverable until the grace period ends.',
            icon: Trash2,
            visible: can('core.users.delete') && !isDeleted,
            disabled: isSelf,
            confirm: {
                title: `Delete ${user.name}?`,
                description:
                    "They're signed out immediately and the account is hidden. You can restore it from the Deleted view until the grace period ends, after which it is permanently removed.",
                confirmLabel: 'Delete account',
            },
            perform: async () => {
                await api.delete(url, { successMessage: 'Account deleted.' });
                router.visit(usersIndex());
            },
        },
    ];

    function trigger(action: Action) {
        if (action.confirm) {
            setPending(action);
        } else {
            action.open?.();
        }
    }

    async function confirmPending() {
        if (!pending?.perform) {
            return;
        }

        const { perform } = pending;
        await run(perform);
        setPending(null);
    }
    const visibleActions = actions.filter((action) => action.visible);

    return (
        <>
            <Head title={user.name} />

            {/* Two columns: everything about the user on the left, the actions on the
                right starting at the very top of the page so a long list never pushes
                them down below the profile. */}
            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                <Link href={usersIndex()} className="inline-block">
                    <Button variant="outlined" className="gap-2">
                        <ArrowLeft className="size-4" />
                        Back to users
                    </Button>
                </Link>

                <div className="flex flex-wrap items-center gap-4">
                    <Avatar size={16} src={user.avatar_url} name={user.name} initialColor="auto" />
                    <div className="min-w-0">
                        <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">{user.name}</h1>
                        <p className="dark:text-dark-300 text-sm text-gray-500">{user.email}</p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            <Badge color={statusColor[user.status]} variant="soft">
                                {user.status.replace('_', ' ')}
                            </Badge>
                            {isDeleted && (
                                <Badge color="error" variant="soft">
                                    Deleted {new Date(user.deleted_at as string).toLocaleDateString()}
                                </Badge>
                            )}
                            {user.roles.map((role) => (
                                <Badge key={role} variant="outlined" className="capitalize">
                                    {role}
                                </Badge>
                            ))}
                        </div>
                    </div>
                </div>

                        <ProfileCard
                            user={user}
                            canEdit={can('core.users.update') && !isDeleted}
                            onSaved={setUser}
                        />

                        <Card className="p-5">
                            <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Account</h2>
                            <dl className="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                                <Fact label="Email verified">
                                    {user.email_verified_at ? (
                                        <Badge color="success" variant="soft">
                                            {new Date(user.email_verified_at).toLocaleDateString()}
                                        </Badge>
                                    ) : (
                                        <Badge color="warning" variant="soft">
                                            Unverified
                                        </Badge>
                                    )}
                                </Fact>
                                <Fact label="Two-factor authentication">
                                    {user.two_factor_enabled ? (
                                        <Badge color="success" variant="soft">
                                            Enabled
                                        </Badge>
                                    ) : (
                                        <Badge color="neutral" variant="soft">
                                            Off
                                        </Badge>
                                    )}
                                </Fact>
                                <Fact label="Member since">{new Date(user.created_at).toLocaleString()}</Fact>
                                <Fact label="Direct permissions">
                                    {user.permissions.length > 0 ? (
                                        <div className="flex flex-wrap gap-1">
                                            {user.permissions.map((permission) => (
                                                <Badge key={permission} variant="outlined">
                                                    {permission}
                                                </Badge>
                                            ))}
                                        </div>
                                    ) : (
                                        <span className="text-gray-400">None — permissions come from roles</span>
                                    )}
                                </Fact>
                            </dl>
                        </Card>
                    </div>

                <Card className="h-fit p-5">
                        <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Actions</h2>
                        {visibleActions.length === 0 ? (
                            <p className="dark:text-dark-300 mt-3 text-sm text-gray-500">
                                You don&apos;t have permission to act on this user.
                            </p>
                        ) : (
                            <ul className="mt-3 divide-y divide-gray-100 dark:divide-dark-600">
                                {visibleActions.map((action) => (
                                    <li key={action.key} className="flex items-start gap-3 py-2">
                                        <ActionIcon
                                            icon={action.icon}
                                            tone={action.tone}
                                            label={action.label}
                                            disabled={busy || action.disabled}
                                            onClick={() => trigger(action)}
                                        />
                                        <div className="min-w-0">
                                            <button
                                                type="button"
                                                disabled={busy || action.disabled}
                                                onClick={() => trigger(action)}
                                                className="dark:text-dark-100 cursor-pointer text-left text-sm font-medium text-gray-800 hover:underline disabled:cursor-not-allowed disabled:no-underline disabled:opacity-50"
                                            >
                                                {action.label}
                                            </button>
                                            <p className="dark:text-dark-300 text-xs text-gray-500">
                                                {action.description}
                                                {action.disabled && isSelf ? ' (not available on your own account)' : ''}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                </Card>
            </div>

            <RolesDialog
                user={user}
                open={rolesOpen}
                onOpenChange={setRolesOpen}
                onSaved={(roles) => run(() => api.patch(`${url}/roles`, { roles }, { successMessage: 'Roles updated.' }))}
            />
            <DirectPermissionsDialog
                user={user}
                permissionGroups={permissionGroups}
                open={permissionsOpen}
                onOpenChange={setPermissionsOpen}
                onSaved={(permissions) =>
                    run(() => api.patch(`${url}/permissions`, { permissions }, { successMessage: 'Permissions updated.' }))
                }
            />
            <SetPasswordDialog
                open={passwordOpen}
                onOpenChange={setPasswordOpen}
                userName={user.name}
                onSubmit={async (password, password_confirmation) => {
                    await api.put(`${url}/password`, { password, password_confirmation }, { silent: true });
                    toast.success(`Password set for ${user.name}. They have been signed out everywhere.`);
                }}
            />
            <ImpersonateDialog user={user} open={impersonateOpen} onOpenChange={setImpersonateOpen} />
            <ElevateDialog user={user} open={elevateOpen} onOpenChange={setElevateOpen} />

            <ConfirmDialog
                open={pending !== null}
                onOpenChange={(open) => !open && setPending(null)}
                title={pending?.confirm?.title ?? ''}
                description={pending?.confirm?.description ?? ''}
                confirmLabel={pending?.confirm?.confirmLabel ?? 'Confirm'}
                tone={pending?.tone ?? 'danger'}
                icon={pending?.icon}
                processing={busy}
                onConfirm={confirmPending}
            />
        </>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="dark:text-dark-300 text-xs tracking-wide text-gray-500 uppercase">{label}</dt>
            <dd className="dark:text-dark-100 mt-1 text-sm text-gray-800">{children}</dd>
        </div>
    );
}

function ProfileCard({
    user,
    canEdit,
    onSaved,
}: {
    user: AdminUser;
    canEdit: boolean;
    onSaved: (user: AdminUser) => void;
}) {
    const [name, setName] = useState(user.name);
    const [email, setEmail] = useState(user.email);
    const [phone, setPhone] = useState(user.phone ?? '');
    const [jobTitle, setJobTitle] = useState(user.job_title ?? '');
    const [bio, setBio] = useState(user.bio ?? '');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    async function handleSave(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const { data } = await api.patch<{ data: AdminUser }>(
                `/admin/users/${user.id}`,
                { name, email, phone: phone || null, job_title: jobTitle || null, bio: bio || null },
                { successMessage: 'Profile saved.' },
            );
            onSaved(data);
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors(
                    Object.fromEntries(
                        Object.entries(error.validationErrors ?? {}).map(([key, messages]) => [key, messages[0]]),
                    ),
                );
            } else {
                throw error;
            }
        } finally {
            setProcessing(false);
        }
    }

    return (
        <Card id="profile-card" className="scroll-mt-24 p-5">
            <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Profile</h2>
            <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                {canEdit ? 'Edit this user’s details.' : 'You can view but not edit this user’s details.'}
            </p>

            <form onSubmit={handleSave} className="mt-4 space-y-4">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <Input label="Name" value={name} disabled={!canEdit} onChange={(e) => setName(e.target.value)} error={errors.name} />
                    <Input label="Email" type="email" value={email} disabled={!canEdit} onChange={(e) => setEmail(e.target.value)} error={errors.email} />
                    <Input label="Phone" value={phone} disabled={!canEdit} onChange={(e) => setPhone(e.target.value)} error={errors.phone} />
                    <Input label="Job title" value={jobTitle} disabled={!canEdit} onChange={(e) => setJobTitle(e.target.value)} error={errors.job_title} />
                </div>
                <Textarea label="Bio" rows={3} value={bio} disabled={!canEdit} onChange={(e) => setBio(e.target.value)} error={errors.bio} />

                {canEdit && (
                    <Button type="submit" color="primary" disabled={processing}>
                        {processing && <Spinner className="size-4" />}
                        Save changes
                    </Button>
                )}
            </form>
        </Card>
    );
}

UserShow.layout = {
    breadcrumbs: [
        {
            title: 'Users',
            href: usersIndex(),
        },
        {
            title: 'User',
            href: dashboard(),
        },
    ],
};
