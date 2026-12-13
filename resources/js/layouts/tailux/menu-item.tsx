import { Link } from '@inertiajs/react';
import clsx from 'clsx';
import { useBreakpointsContext } from '@tailux/app/contexts/breakpoint/context';
import { useSidebarContext } from '@tailux/app/contexts/sidebar/context';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { isNavItemActive } from '@/layouts/tailux/navigation';
import type { NavEntry } from '@/layouts/tailux/navigation';

export default function MenuItem({ item }: { item: NavEntry }) {
    const { currentUrl } = useCurrentUrl();
    const { lgAndDown } = useBreakpointsContext();
    const { close } = useSidebarContext();
    const isActive = isNavItemActive(item, currentUrl);
    const Icon = item.icon;

    return (
        <Link
            href={item.href}
            onClick={() => lgAndDown && close()}
            className={clsx(
                'group flex items-center gap-3 rounded-lg border px-2 py-1.5 text-sm font-semibold outline-hidden transition-colors',
                isActive
                    ? 'border-primary-200 bg-primary-50 text-primary-700 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-400'
                    : 'dark:text-dark-200 dark:hover:bg-dark-600/60 border-transparent text-gray-700 hover:bg-gray-100',
            )}
        >
            {Icon && (
                <span
                    className={clsx(
                        'flex size-8 shrink-0 items-center justify-center rounded-lg transition-colors',
                        isActive
                            ? 'bg-primary-500 text-white'
                            : 'dark:bg-dark-600 dark:text-dark-300 bg-gray-100 text-gray-500 group-hover:text-gray-700 dark:group-hover:text-dark-100',
                    )}
                >
                    <Icon className="size-4" strokeWidth={2} />
                </span>
            )}
            <span className="truncate">{item.title}</span>
        </Link>
    );
}
