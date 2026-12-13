import { navItemVisible } from '@/lib/permissions';
import { Link, usePage } from '@inertiajs/react';
import clsx from 'clsx';
import { ChevronLeft } from 'lucide-react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { isNavItemActive } from '@/layouts/tailux/navigation';
import type { NavGroup } from '@/layouts/tailux/navigation';
import { useBreakpointsContext } from '@tailux/app/contexts/breakpoint/context';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { Button } from '@tailux/components/ui';

/**
 * The Main Layout's wider flyout panel (demots' "PrimePanel") — shows the
 * currently-selected rail group's items as full-text links, offset to sit
 * beside the narrow icon rail (MainPanel) via --main-panel-width in layouts.css.
 */
export default function PrimePanel({
    group,
    close,
}: {
    group?: NavGroup;
    close: () => void;
}) {
    const { cardSkin } = useThemeContext();
    const { lgAndDown } = useBreakpointsContext();
    const { currentUrl } = useCurrentUrl();
    const { auth, modules, apiDocsEnabled } = usePage().props;

    const items = (group?.items ?? []).filter(
        (item) => navItemVisible(item, auth.user, modules, apiDocsEnabled),
    );

    return (
        <div
            className={clsx(
                'prime-panel flex h-full flex-col',
                cardSkin === 'shadow'
                    ? 'shadow-soft dark:shadow-dark-900/60'
                    : 'dark:border-dark-600/80 ltr:border-r rtl:border-l',
            )}
        >
            <div
                className={clsx(
                    'flex h-full grow flex-col bg-white ltr:pl-(--main-panel-width) rtl:pr-(--main-panel-width)',
                    cardSkin === 'shadow' ? 'dark:bg-dark-750' : 'dark:bg-dark-900',
                )}
            >
                <div className="relative flex h-16 w-full shrink-0 items-center justify-between pr-1 pl-4 rtl:pr-4 rtl:pl-1">
                    <p className="dark:text-dark-100 truncate text-base tracking-wider text-gray-800">
                        {group?.title}
                    </p>
                    <Button
                        onClick={close}
                        isIcon
                        variant="flat"
                        className="size-7 rounded-full xl:hidden"
                    >
                        <ChevronLeft className="size-6 rtl:rotate-180" />
                    </Button>
                </div>

                <div className="flex h-full flex-1 flex-col space-y-0.5 px-4 pb-6">
                    {items.map((item) => {
                        const isActive = isNavItemActive(item, currentUrl);
                        const Icon = item.icon;

                        return (
                            <Link
                                key={item.title}
                                href={item.href}
                                onClick={() => lgAndDown && close()}
                                className={clsx(
                                    'flex items-center gap-3 rounded-md px-1 outline-hidden transition-colors duration-300 ease-in-out',
                                    isActive
                                        ? 'text-primary-600 dark:text-primary-400 font-medium'
                                        : 'dark:text-dark-200 dark:hover:text-dark-50 text-gray-600 hover:text-gray-900',
                                )}
                                style={{ height: '34px' }}
                            >
                                {Icon && <Icon className="size-4.5 shrink-0" />}
                                <span className="text-xs-plus truncate tracking-wide">
                                    {item.title}
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
