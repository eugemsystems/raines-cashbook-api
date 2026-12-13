import { Head, router, usePage } from '@inertiajs/react';
import { Mail, Pencil, Phone, User as UserIcon, X } from 'lucide-react';
import { FormEvent, useState } from 'react';
import DeleteUser from '@/components/delete-user';
import ManageSocialAccounts from '@/components/manage-social-accounts';
import SettingsSection, {
    SettingsDivider,
} from '@/components/settings-section';
import { api, ApiError } from '@/lib/api';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
import { Avatar, Button, Input, Textarea } from '@tailux/components/ui';

type PageProps = {
    auth: Auth;
};

export default function Profile({
    mustVerifyEmail,
}: {
    mustVerifyEmail: boolean;
}) {
    const { auth } = usePage<PageProps>().props;
    const [name, setName] = useState(auth.user.name);
    const [email, setEmail] = useState(auth.user.email);
    const [phone, setPhone] = useState(auth.user.phone ?? '');
    const [jobTitle, setJobTitle] = useState(auth.user.job_title ?? '');
    const [bio, setBio] = useState(auth.user.bio ?? '');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saved, setSaved] = useState(false);
    const [verificationSent, setVerificationSent] = useState(false);
    const [avatarProcessing, setAvatarProcessing] = useState(false);

    async function handleSubmit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        setSaved(false);

        try {
            await api.put('/profile', {
                name,
                email,
                phone: phone || null,
                job_title: jobTitle || null,
                bio: bio || null,
            }, { successMessage: 'Profile saved.' });
            setSaved(true);
            router.reload({ only: ['auth'] });
        } catch (error) {
            if (error instanceof ApiError) {
                setErrors(
                    Object.fromEntries(
                        Object.entries(error.validationErrors ?? {}).map(
                            ([key, messages]) => [key, messages[0]],
                        ),
                    ),
                );
            }
        } finally {
            setProcessing(false);
        }
    }

    async function handleResendVerification() {
        await api.post('/auth/email/verification-notification');
        setVerificationSent(true);
    }

    async function handleAvatarUpload(
        event: React.ChangeEvent<HTMLInputElement>,
    ) {
        const file = event.target.files?.[0];
        if (!file) {
            return;
        }

        setAvatarProcessing(true);

        try {
            const formData = new FormData();
            formData.append('avatar', file);
            await api.post('/profile/avatar', formData);
            router.reload({ only: ['auth'] });
        } finally {
            setAvatarProcessing(false);
            event.target.value = '';
        }
    }

    async function handleAvatarRemove() {
        setAvatarProcessing(true);

        try {
            await api.delete('/profile/avatar');
            router.reload({ only: ['auth'] });
        } finally {
            setAvatarProcessing(false);
        }
    }

    return (
        <>
            <Head title="Profile settings" />

            <SettingsSection
                title="General"
                description="Update your account settings."
            >
                <form onSubmit={handleSubmit}>
                    <div className="mt-4 flex flex-col space-y-1.5">
                        <span className="dark:text-dark-100 text-base font-medium text-gray-800">
                            Avatar
                        </span>
                        <Avatar
                            size={20}
                            src={auth.user.avatar_url}
                            name={auth.user.name}
                            initialColor="auto"
                            classNames={{
                                root: 'ring-primary-600 dark:ring-primary-500 dark:ring-offset-dark-700 rounded-xl ring-offset-3 ring-offset-white transition-all hover:ring-3',
                                display: 'rounded-xl',
                            }}
                            indicator={
                                <div className="dark:bg-dark-700 absolute right-0 bottom-0 -m-1 flex items-center justify-center rounded-full bg-white">
                                    {auth.user.avatar_url ? (
                                        <Button
                                            type="button"
                                            isIcon
                                            className="size-6 rounded-full"
                                            disabled={avatarProcessing}
                                            onClick={handleAvatarRemove}
                                        >
                                            <X className="size-4" />
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            isIcon
                                            className="relative size-6 rounded-full"
                                            disabled={avatarProcessing}
                                        >
                                            <Pencil className="size-3.5" />
                                            <input
                                                type="file"
                                                accept="image/*"
                                                className="absolute inset-0 cursor-pointer opacity-0"
                                                disabled={avatarProcessing}
                                                onChange={handleAvatarUpload}
                                            />
                                        </Button>
                                    )}
                                </div>
                            }
                        />
                    </div>

                    <div className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 [&_.prefix]:pointer-events-none">
                        <Input
                            label="Full name"
                            placeholder="Enter your name"
                            className="rounded-xl"
                            prefix={<UserIcon className="size-4.5" />}
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            error={errors.name}
                        />

                        <div>
                            <Input
                                label="Email"
                                placeholder="Enter your email"
                                className="rounded-xl"
                                prefix={<Mail className="size-4.5" />}
                                value={email}
                                onChange={(e) => setEmail(e.target.value)}
                                error={errors.email}
                            />

                            {mustVerifyEmail &&
                                auth.user.email_verified_at === null && (
                                    <div className="mt-2">
                                        <p className="dark:text-dark-300 text-sm text-gray-500">
                                            Unverified.{' '}
                                            <button
                                                type="button"
                                                onClick={
                                                    handleResendVerification
                                                }
                                                className="text-primary-600 dark:text-primary-400 cursor-pointer underline"
                                            >
                                                Resend verification email
                                            </button>
                                        </p>
                                        {verificationSent && (
                                            <p className="text-success mt-1 text-xs">
                                                Verification link sent.
                                            </p>
                                        )}
                                    </div>
                                )}
                        </div>

                        <Input
                            label="Phone number"
                            placeholder="Phone number"
                            className="rounded-xl"
                            prefix={<Phone className="size-4.5" />}
                            value={phone}
                            onChange={(e) => setPhone(e.target.value)}
                            error={errors.phone}
                        />

                        <Input
                            label="Job title"
                            placeholder="Job title"
                            className="rounded-xl"
                            value={jobTitle}
                            onChange={(e) => setJobTitle(e.target.value)}
                            error={errors.job_title}
                        />

                        <Textarea
                            label="Bio"
                            placeholder="A short bio"
                            className="rounded-xl sm:col-span-2"
                            rows={3}
                            value={bio}
                            onChange={(e) => setBio(e.target.value)}
                            error={errors.bio}
                        />
                    </div>

                    <div className="mt-8 flex justify-end space-x-3">
                        <Button
                            type="submit"
                            className="min-w-[7rem]"
                            color="primary"
                            disabled={processing}
                            data-test="update-profile-button"
                        >
                            Save
                        </Button>
                    </div>

                    {saved && (
                        <p className="text-success mt-2 text-end text-sm font-medium">
                            Saved.
                        </p>
                    )}
                </form>

                <SettingsDivider />

                <ManageSocialAccounts />

                <SettingsDivider />

                <DeleteUser />
            </SettingsSection>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profile settings',
            href: edit(),
        },
    ],
};
