import { Link, usePage } from '@inertiajs/react';
import clsx from 'clsx';
import { LogOut, Palette } from 'lucide-react';
import { useBreakpointsContext } from '@tailux/app/contexts/breakpoint/context';
import { useSidebarContext } from '@tailux/app/contexts/sidebar/context';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { ScrollShadow } from '@tailux/components/ui';
import AppLogoIcon from '@/components/app-logo-icon';
import { useLogout } from '@/hooks/use-logout';
import ProfileMenu from '@/layouts/tailux/profile-menu';
import type { NavGroup } from '@/layouts/tailux/navigation';
import { edit as editAppearance } from '@/routes/appearance';
import { home } from '@/routes';

/**
 * The Main Layout's narrow, permanent icon rail (demots' oddly-named
 * "MainPanel" — the wider flyout is "PrimePanel", see prime-panel.tsx).
 * Shows the favicon-sized brand mark, not the full logo — there's no room
 * for a wordmark at this width, same as the real theme's icon-only Logo.
 */
export default function MainPanel({
    groups,
    activeGroup,
    onSelectGroup,
}: {
    groups: NavGroup[];
    activeGroup?: NavGroup;
    onSelectGroup: (group: NavGroup) => void;
}) {
    const { cardSkin } = useThemeContext();
    const { lgAndDown } = useBreakpointsContext();
    const { close } = useSidebarContext();
    const { faviconUrl } = usePage().props;
    const logout = useLogout();

    return (
        <div className="main-panel">
            <div
                className={clsx(
                    'border-gray-150 dark:border-dark-600/80 flex h-full w-full flex-col items-center bg-white ltr:border-r rtl:border-l',
                    cardSkin === 'shadow' ? 'dark:bg-dark-750' : 'dark:bg-dark-900',
                )}
            >
                <div className="flex pt-3.5">
                    <Link href={home()} onClick={() => lgAndDown && close()}>
                        {faviconUrl ? (
                            <img
                                src={faviconUrl}
                                alt=""
                                className="size-10 rounded-md object-contain"
                            />
                        ) : (
                            <AppLogoIcon className="text-primary-600 dark:text-primary-400 size-10 fill-current" />
                        )}
                    </Link>
                </div>

                <ScrollShadow className="hide-scrollbar flex w-full grow flex-col items-center space-y-3 overflow-y-auto pt-5">
                    {groups.map((group) => (
                        <RailItem
                            key={group.title}
                            title={group.title}
                            icon={group.icon}
                            isActive={group === activeGroup}
                            onClick={() => onSelectGroup(group)}
                        />
                    ))}
                </ScrollShadow>

                <div className="flex flex-col items-center space-y-3 py-2.5">
                    <RailItem
                        title="Appearance"
                        icon={Palette}
                        component={Link}
                        href={editAppearance()}
                        onClick={() => lgAndDown && close()}
                    />
                    <RailItem title="Log out" icon={LogOut} onClick={logout} />
                    <ProfileMenu />
                </div>
            </div>
        </div>
    );
}

function RailItem({
    title,
    icon: Icon,
    isActive,
    component: Component = 'button',
    ...rest
}: {
    title: string;
    icon: React.ComponentType<{ className?: string }>;
    isActive?: boolean;
    component?: React.ElementType;
    [key: string]: unknown;
}) {
    return (
        <Component
            title={title}
            className={clsx(
                'relative flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-lg outline-hidden transition-colors duration-200',
                isActive
                    ? 'bg-primary-600/10 text-primary-600 dark:bg-primary-400/15 dark:text-primary-400'
                    : 'hover:bg-primary-600/20 focus:bg-primary-600/20 active:bg-primary-600/25 dark:text-dark-200 dark:hover:bg-dark-300/20 dark:focus:bg-dark-300/20 dark:active:bg-dark-300/25 text-gray-500',
            )}
            {...rest}
        >
            <Icon className="size-6" />
        </Component>
    );
}
