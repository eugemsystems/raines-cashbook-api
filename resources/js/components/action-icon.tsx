import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import clsx from 'clsx';
import {
    ArchiveRestore,
    Ban,
    Eye,
    KeyRound,
    LogOut,
    MailCheck,
    MoreVertical,
    Pencil,
    Plus,
    ShieldCheck,
    Trash2,
    UserCog,
} from 'lucide-react';
import { forwardRef } from 'react';
import type { ButtonHTMLAttributes } from 'react';
import type { LucideIcon } from 'lucide-react';

/**
 * The one look every action icon in the app shares: an outlined, rounded
 * square whose border and icon take the colour of what the action does —
 * red for destructive, green for restore/verify, and so on — so the meaning
 * reads before the label does.
 */
export type ActionTone =
    | 'danger'
    | 'success'
    | 'warning'
    | 'info'
    | 'primary'
    | 'neutral'
    | 'orange'
    | 'purple'
    | 'pink'
    | 'teal'
    | 'indigo'
    | 'cyan'
    | 'rose';

const TONES: Record<ActionTone, string> = {
    danger: 'border-error/50 text-error hover:bg-error/10 focus-visible:ring-error/40 dark:border-error-lighter/40 dark:text-error-lighter',
    success: 'border-success/50 text-success hover:bg-success/10 focus-visible:ring-success/40 dark:border-success-lighter/40 dark:text-success-lighter',
    warning: 'border-warning/60 text-warning-darker hover:bg-warning/10 focus-visible:ring-warning/40 dark:border-warning-lighter/40 dark:text-warning-lighter',
    info: 'border-info/50 text-info hover:bg-info/10 focus-visible:ring-info/40 dark:border-info-lighter/40 dark:text-info-lighter',
    primary: 'border-primary-500/50 text-primary-600 hover:bg-primary-500/10 focus-visible:ring-primary-500/40 dark:border-primary-400/40 dark:text-primary-400',
    orange: 'border-orange-500/50 text-orange-600 hover:bg-orange-500/10 focus-visible:ring-orange-500/40 dark:border-orange-400/40 dark:text-orange-400',
    purple: 'border-purple-500/50 text-purple-600 hover:bg-purple-500/10 focus-visible:ring-purple-500/40 dark:border-purple-400/40 dark:text-purple-400',
    pink: 'border-pink-500/50 text-pink-600 hover:bg-pink-500/10 focus-visible:ring-pink-500/40 dark:border-pink-400/40 dark:text-pink-400',
    teal: 'border-teal-500/50 text-teal-600 hover:bg-teal-500/10 focus-visible:ring-teal-500/40 dark:border-teal-400/40 dark:text-teal-400',
    indigo: 'border-indigo-500/50 text-indigo-600 hover:bg-indigo-500/10 focus-visible:ring-indigo-500/40 dark:border-indigo-400/40 dark:text-indigo-400',
    cyan: 'border-cyan-500/50 text-cyan-600 hover:bg-cyan-500/10 focus-visible:ring-cyan-500/40 dark:border-cyan-400/40 dark:text-cyan-400',
    rose: 'border-rose-500/50 text-rose-600 hover:bg-rose-500/10 focus-visible:ring-rose-500/40 dark:border-rose-400/40 dark:text-rose-400',
    neutral: 'border-gray-300 text-gray-600 hover:bg-gray-100 focus-visible:ring-gray-400/40 dark:border-dark-400 dark:text-dark-200 dark:hover:bg-dark-600',
};

/** A softer, background-tinted chip in the same tone — for a static icon
 * next to a heading rather than a clickable action (e.g. a settings
 * subsection's icon, or a link row's leading icon). */
export const ICON_CHIP_TONES: Record<ActionTone, string> = {
    danger: 'bg-error/10 text-error dark:text-error-lighter',
    success: 'bg-success/10 text-success dark:text-success-lighter',
    warning: 'bg-warning/10 text-warning-darker dark:text-warning-lighter',
    info: 'bg-info/10 text-info dark:text-info-lighter',
    primary: 'bg-primary-500/10 text-primary-600 dark:text-primary-400',
    orange: 'bg-orange-500/10 text-orange-600 dark:text-orange-400',
    purple: 'bg-purple-500/10 text-purple-600 dark:text-purple-400',
    pink: 'bg-pink-500/10 text-pink-600 dark:text-pink-400',
    teal: 'bg-teal-500/10 text-teal-600 dark:text-teal-400',
    indigo: 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400',
    cyan: 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-400',
    rose: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
    neutral: 'bg-gray-200 text-gray-600 dark:bg-dark-600 dark:text-dark-200',
};

function actionIconClasses(tone: ActionTone, className?: string): string {
    return clsx(
        'inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-lg border bg-transparent outline-hidden transition-colors focus-visible:ring-2 disabled:pointer-events-none disabled:opacity-40',
        TONES[tone],
        className,
    );
}

type ActionIconProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    icon: LucideIcon;
    /** Accessible name and hover tooltip — every icon-only control needs one. */
    label: string;
    tone?: ActionTone;
};

/** Forwards its ref and spreads extra props so it works as a Radix `asChild` trigger (dialogs, dropdowns). */
export const ActionIcon = forwardRef<HTMLButtonElement, ActionIconProps>(
    ({ icon: Icon, label, tone = 'neutral', className, type = 'button', ...props }, ref) => (
        <button
            ref={ref}
            type={type}
            title={label}
            aria-label={label}
            className={actionIconClasses(tone, className)}
            {...props}
        >
            <Icon className="size-4" aria-hidden />
        </button>
    ),
);
ActionIcon.displayName = 'ActionIcon';

/** The same look as a navigation link, for actions that go to another page (e.g. View). */
export function ActionIconLink({
    icon: Icon,
    label,
    tone = 'neutral',
    className,
    href,
}: {
    icon: LucideIcon;
    label: string;
    tone?: ActionTone;
    className?: string;
    href: InertiaLinkProps['href'];
}) {
    return (
        <Link href={href} title={label} aria-label={label} className={actionIconClasses(tone, className)}>
            <Icon className="size-4" aria-hidden />
        </Link>
    );
}

type PresetProps = Omit<ActionIconProps, 'icon' | 'tone' | 'label'> & { label?: string };

function preset(icon: LucideIcon, tone: ActionTone, defaultLabel: string, displayName: string) {
    const Component = forwardRef<HTMLButtonElement, PresetProps>(({ label = defaultLabel, ...props }, ref) => (
        <ActionIcon ref={ref} icon={icon} tone={tone} label={label} {...props} />
    ));
    Component.displayName = displayName;

    return Component;
}

// One component per action, used the same way everywhere in the app.
export const DeleteAction = preset(Trash2, 'danger', 'Delete', 'DeleteAction');
export const BlockAction = preset(Ban, 'danger', 'Block', 'BlockAction');
export const RevokeAction = preset(LogOut, 'orange', 'Revoke', 'RevokeAction');
export const EditAction = preset(Pencil, 'primary', 'Edit', 'EditAction');
export const AddAction = preset(Plus, 'primary', 'Add', 'AddAction');
export const ManageRolesAction = preset(UserCog, 'indigo', 'Manage roles', 'ManageRolesAction');
export const PermissionsAction = preset(ShieldCheck, 'teal', 'Manage permissions', 'PermissionsAction');
export const ViewAction = preset(Eye, 'info', 'View', 'ViewAction');
export const ResetPasswordAction = preset(KeyRound, 'warning', 'Send password reset', 'ResetPasswordAction');
export const RestoreAction = preset(ArchiveRestore, 'success', 'Restore', 'RestoreAction');
export const VerifyAction = preset(MailCheck, 'success', 'Mark as verified', 'VerifyAction');
export const MoreAction = preset(MoreVertical, 'neutral', 'More actions', 'MoreAction');
