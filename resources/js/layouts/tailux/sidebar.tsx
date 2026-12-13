import { Link } from '@inertiajs/react';
import clsx from 'clsx';
import { PanelLeftClose } from 'lucide-react';
import { createPortal } from 'react-dom';
import { useEffect, useMemo, useState } from 'react';
import { useBreakpointsContext } from '@tailux/app/contexts/breakpoint/context';
import { useSidebarContext } from '@tailux/app/contexts/sidebar/context';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { Button } from '@tailux/components/ui';
import BrandLogo from '@/components/brand-logo';
import { useCurrentUrl } from '@/hooks/use-current-url';
import MenuGroup from '@/layouts/tailux/menu-group';
import { isNavItemActive, navigation } from '@/layouts/tailux/navigation';
import { home } from '@/routes';

export default function Sidebar() {
    const { cardSkin } = useThemeContext();
    const { lgAndDown } = useBreakpointsContext();
    const { isExpanded, close } = useSidebarContext();
    const { currentUrl } = useCurrentUrl();

    // Accordion: only the group holding the active link is open. Navigating
    // to a link in a different group opens that group and closes the rest.
    const activeGroupTitle = useMemo(
        () =>
            navigation.find((group) =>
                group.items.some((item) => isNavItemActive(item, currentUrl)),
            )?.title,
        [currentUrl],
    );

    const [openGroup, setOpenGroup] = useState(activeGroupTitle);

    useEffect(() => {
        if (activeGroupTitle && activeGroupTitle !== openGroup) {
            setOpenGroup(activeGroupTitle);
        }
        // Only re-sync when the route's active group changes, not on every
        // manual toggle of openGroup.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeGroupTitle]);

    return (
        <div
            className={clsx(
                'sidebar-panel',
                cardSkin === 'shadow'
                    ? 'shadow-soft dark:shadow-dark-900/60'
                    : 'dark:border-dark-600/80 border-gray-200 ltr:border-r rtl:border-l',
            )}
        >
            <div
                className={clsx(
                    'flex h-full grow flex-col bg-white',
                    cardSkin === 'shadow' ? 'dark:bg-dark-750' : 'dark:bg-dark-900',
                )}
            >
                <header className="relative flex h-20 shrink-0 items-center justify-between ltr:pr-3 ltr:pl-6 rtl:pr-6 rtl:pl-3">
                    <Link href={home()} className="flex items-center">
                        <BrandLogo className="object-contain size-20" />
                    </Link>
                    <div className="xl:hidden">
                        <Button
                            onClick={close}
                            variant="flat"
                            isIcon
                            className="size-6 rounded-full"
                        >
                            <PanelLeftClose className="size-5 rtl:rotate-180" />
                        </Button>
                    </div>
                </header>

                <div className="h-full overflow-x-hidden overflow-y-auto pb-6">
                    <div>
                        {navigation.map((group) => (
                            <MenuGroup
                                key={group.title}
                                group={group}
                                isOpened={openGroup === group.title}
                                onToggle={() =>
                                    setOpenGroup((current) =>
                                        current === group.title ? undefined : group.title,
                                    )
                                }
                            />
                        ))}
                    </div>
                </div>
            </div>

            {lgAndDown &&
                isExpanded &&
                createPortal(
                    <div
                        onClick={close}
                        className="fixed inset-0 z-20 bg-gray-900/50 backdrop-blur-sm transition-opacity dark:bg-black/40"
                    />,
                    document.body,
                )}
        </div>
    );
}
