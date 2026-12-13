import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { useRoleOptions } from '@/hooks/use-role-options';
import { api, ApiError } from '@/lib/api';
import { create as createUser, edit as usersIndex, show } from '@/routes/admin/users';
import { Button, Card, Checkbox, Input, Spinner } from '@tailux/components/ui';
import type { AdminUser } from '@/pages/admin/users';

export default function UserCreate() {
    const ROLES = useRoleOptions();
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [phone, setPhone] = useState('');
    const [jobTitle, setJobTitle] = useState('');
    const [bio, setBio] = useState('');
    const [roles, setRoles] = useState<string[]>([]);
    const [verifyEmail, setVerifyEmail] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function toggleRole(role: string) {
        setRoles((prev) => (prev.includes(role) ? prev.filter((r) => r !== role) : [...prev, role]));
    }

    async function handleSubmit(event: React.FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        try {
            const { data } = await api.post<{ data: AdminUser }>(
                '/admin/users',
                {
                    name,
                    email,
                    phone: phone || null,
                    job_title: jobTitle || null,
                    bio: bio || null,
                    roles,
                    verify_email: verifyEmail,
                },
                { successMessage: `${name} created — an invitation to set a password was emailed.` },
            );

            router.visit(show(data.ulid));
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
        <>
            <Head title="Add user" />

            <div className="mx-auto w-full max-w-3xl space-y-6">
                <Link href={usersIndex()} className="inline-block">
                    <Button variant="outlined" className="gap-2">
                        <ArrowLeft className="size-4" />
                        Back to users
                    </Button>
                </Link>

                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Add a new user</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                        They&apos;ll receive an email to set their own password — nobody, including you, ever sees it.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="p-5">
                        <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Account</h2>
                        <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Input label="Name" value={name} onChange={(e) => setName(e.target.value)} error={errors.name} />
                            <Input label="Email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} error={errors.email} />
                        </div>
                        <div className="mt-4">
                            <Checkbox
                                label="Automatically verify email address"
                                checked={verifyEmail}
                                onChange={(e) => setVerifyEmail(e.target.checked)}
                            />
                            <p className="mt-1 pl-6 text-xs text-gray-400">
                                Skips the verification email — use for an account you already know is legitimate.
                            </p>
                        </div>
                    </Card>

                    <Card className="p-5">
                        <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Profile</h2>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Optional — can also be filled in later.</p>
                        <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Input label="Phone" value={phone} onChange={(e) => setPhone(e.target.value)} error={errors.phone} />
                            <Input label="Job title" value={jobTitle} onChange={(e) => setJobTitle(e.target.value)} error={errors.job_title} />
                        </div>
                        <div className="mt-4">
                            <label className="dark:text-dark-100 mb-1 block text-sm font-medium text-gray-700" htmlFor="bio">
                                Bio
                            </label>
                            <textarea
                                id="bio"
                                rows={4}
                                value={bio}
                                onChange={(e) => setBio(e.target.value)}
                                className="dark:border-dark-450 dark:bg-dark-900 w-full rounded-xl border border-gray-300 bg-transparent px-3 py-2 text-sm"
                            />
                            {errors.bio && <p className="text-error mt-1 text-xs">{errors.bio}</p>}
                        </div>
                    </Card>

                    <Card className="p-5">
                        <h2 className="dark:text-dark-100 text-base font-semibold text-gray-800">Roles</h2>
                        <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">
                            Optional — permissions can also be granted directly from the user&apos;s page.
                        </p>
                        <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
                            {ROLES.map((role) => (
                                <Checkbox
                                    key={role}
                                    label={<span className="capitalize">{role}</span>}
                                    checked={roles.includes(role)}
                                    onChange={() => toggleRole(role)}
                                />
                            ))}
                        </div>
                        {errors.roles && <p className="text-error mt-2 text-xs">{errors.roles}</p>}
                    </Card>

                    <div className="flex items-center gap-3">
                        <Button type="submit" color="primary" disabled={processing}>
                            {processing && <Spinner className="size-4" />}
                            Create user
                        </Button>
                        <Link href={usersIndex()}>
                            <Button type="button" variant="outlined">
                                Cancel
                            </Button>
                        </Link>
                    </div>
                </form>
            </div>
        </>
    );
}

UserCreate.layout = {
    breadcrumbs: [
        { title: 'Users', href: usersIndex() },
        { title: 'Add user', href: createUser() },
    ],
};
