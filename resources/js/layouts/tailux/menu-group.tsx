import { navItemVisible } from '@/lib/permissions';
import { usePage } from '@inertiajs/react';
import clsx from 'clsx';
import { ChevronDown } from 'lucide-react';
import MenuItem from '@/layouts/tailux/menu-item';
import type { NavGroup } from '@/layouts/tailux/navigation';
import { Collapse } from '@tailux/components/ui';

export default function MenuGroup({
    group,
    isOpened,
    onToggle,
}: {
    group: NavGroup;
    /** Accordion state lives in the parent sidebar — only one group open at a time. */
    isOpened: boolean;
    onToggle: () => void;
}) {
    const { auth, modules, apiDocsEnabled } = usePage().props;
    const items = group.items.filter(
        (item) => navItemVisible(item, auth.user, modules, apiDocsEnabled),
    );

    if (items.length === 0) {
        return null;
    }

    return (
        <div className="px-3 pt-1.5">
            <button
                onClick={onToggle}
                className={clsx(
                    'flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2.5 text-xs font-semibold tracking-wider uppercase outline-hidden transition-colors',
                    isOpened
                        ? 'border-primary-200 bg-primary-50 text-primary-700 dark:border-primary-500/30 dark:bg-primary-500/10 dark:text-primary-400'
                        : 'dark:border-dark-600/70 dark:bg-dark-800/60 dark:text-dark-300 dark:hover:bg-dark-700 border-gray-200 bg-gray-50 text-gray-500 hover:bg-gray-100',
                )}
            >
                <span className="flex min-w-0 items-center gap-2">
                    <span
                        className={clsx(
                            'size-1.5 shrink-0 rounded-full',
                            isOpened ? 'bg-primary-600 dark:bg-primary-400' : 'bg-gray-400 dark:bg-dark-400',
                        )}
                    />
                    <span className="truncate">{group.title}</span>
                </span>
                <ChevronDown
                    className={clsx(
                        'size-3.5 shrink-0 transition-transform duration-200',
                        isOpened ? 'rotate-180' : 'rotate-0',
                    )}
                />
            </button>

            <Collapse in={isOpened}>
                <div className="dark:border-dark-600/70 mt-2 mb-1 ml-4 flex flex-col gap-1 border-gray-200 ltr:border-l ltr:pl-2 rtl:mr-4 rtl:ml-0 rtl:border-r rtl:pr-2">
                    {items.map((item) => (
                        <MenuItem key={item.title} item={item} />
                    ))}
                </div>
            </Collapse>
        </div>
    );
}
