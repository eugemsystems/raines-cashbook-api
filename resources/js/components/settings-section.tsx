import type { PropsWithChildren, ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import type { ActionTone } from '@/components/action-icon';
import { ICON_CHIP_TONES } from '@/components/action-icon';

/**
 * The Tailux settings sections' own header pattern (h5 + description +
 * divider) — demots/src/app/pages/settings/sections/*.tsx all open this way.
 */
export default function SettingsSection({
    title,
    description,
    children,
}: PropsWithChildren<{ title: string; description?: ReactNode }>) {
    return (
        <div className="w-full">
            <h5 className="dark:text-dark-50 text-lg font-medium text-gray-800">
                {title}
            </h5>
            {description && (
                <p className="dark:text-dark-200 mt-0.5 text-sm text-balance text-gray-500">
                    {description}
                </p>
            )}
            <div className="dark:bg-dark-500 my-5 h-px bg-gray-200" />
            {children}
        </div>
    );
}

export function SettingsSubsection({
    title,
    description,
    icon: Icon,
    tone = 'neutral',
    children,
    className,
}: PropsWithChildren<{
    title: string;
    description?: ReactNode;
    /** A small colored icon chip shown before the title (e.g. one per
     * notification channel on the Communications page). */
    icon?: LucideIcon;
    tone?: ActionTone;
    className?: string;
}>) {
    return (
        <div className={className}>
            <div className="flex items-center gap-2.5">
                {Icon && (
                    <span className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${ICON_CHIP_TONES[tone]}`}>
                        <Icon className="size-4" aria-hidden />
                    </span>
                )}
                <p className="dark:text-dark-100 text-base font-medium text-gray-800">
                    {title}
                </p>
            </div>
            {description && (
                <p className="dark:text-dark-300 mt-0.5 text-sm text-gray-500">
                    {description}
                </p>
            )}
            {children}
        </div>
    );
}

export function SettingsDivider() {
    return <div className="dark:bg-dark-500 my-6 h-px bg-gray-200" />;
}
