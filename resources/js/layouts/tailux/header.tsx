import { Moon, PanelLeftOpen, Sun } from 'lucide-react';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { useSidebarContext } from '@tailux/app/contexts/sidebar/context';
import { Button } from '@tailux/components/ui';
import NotificationBell from '@/layouts/tailux/notification-bell';
import ProfileMenu from '@/layouts/tailux/profile-menu';
import type { BreadcrumbItem } from '@/types';

export default function Header({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    const { toggle } = useSidebarContext();
    const { isDark, setThemeMode } = useThemeContext();

    return (
        <header className="app-header transition-content dark:border-dark-600 dark:bg-dark-900/80 sticky top-0 z-20 flex h-[65px] items-center gap-2 border-b border-gray-200 bg-white/80 px-(--margin-x) backdrop-blur-sm backdrop-saturate-150">
            <div className="xl:hidden">
                <Button
                    onClick={toggle}
                    variant="flat"
                    isIcon
                    className="size-9 rounded-full"
                >
                    <PanelLeftOpen className="size-5" />
                </Button>
            </div>

            <div className="min-w-0 flex-1">
                {breadcrumbs.length > 0 && (
                    <p className="text-xs-plus dark:text-dark-200 truncate font-medium text-gray-800">
                        {breadcrumbs[breadcrumbs.length - 1].title}
                    </p>
                )}
            </div>

            <Button
                onClick={() => setThemeMode(isDark ? 'light' : 'dark')}
                variant="flat"
                isIcon
                className="size-9 rounded-full"
            >
                {isDark ? (
                    <Sun className="size-5" />
                ) : (
                    <Moon className="size-5" />
                )}
            </Button>

            <NotificationBell />

            <ProfileMenu />
        </header>
    );
}
