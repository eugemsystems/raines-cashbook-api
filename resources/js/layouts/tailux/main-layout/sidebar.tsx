import { navItemVisible } from '@/lib/permissions';
import { usePage } from '@inertiajs/react';
import { createPortal } from 'react-dom';
import { useEffect, useMemo, useState } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { isNavItemActive, navigation, type NavGroup } from '@/layouts/tailux/navigation';
import { useBreakpointsContext } from '@tailux/app/contexts/breakpoint/context';
import { useSidebarContext } from '@tailux/app/contexts/sidebar/context';
import MainPanel from './main-panel';
import PrimePanel from './prime-panel';

/**
 * The Main Layout's sidebar (demots' Sideblock/Sidebar) — a narrow icon
 * rail (MainPanel) permanently visible, plus a wider flyout (PrimePanel)
 * showing whichever rail group is selected, opened/closed via the shared
 * sidebar context exactly like Sideblock's single panel.
 */
export default function Sidebar() {
    const { currentUrl } = useCurrentUrl();
    const { name, lgAndDown } = useBreakpointsContext();
    const { isExpanded, open, close } = useSidebarContext();
    const { auth, modules, apiDocsEnabled } = usePage().props;

    // Drop groups this user has no visible items for (e.g. "Admin" for a
    // user with none of its abilities) — otherwise the rail would show an
    // icon that opens an empty panel.
    const groups = useMemo(
        () =>
            navigation.filter((group) =>
                group.items.some(
                    (item) => navItemVisible(item, auth.user, modules, apiDocsEnabled),
                ),
            ),
        [auth.user, modules, apiDocsEnabled],
    );

    const activeGroupFromUrl = useMemo(
        () =>
            groups.find((group) =>
                group.items.some((item) => isNavItemActive(item, currentUrl)),
            ),
        [groups, currentUrl],
    );

    const [activeGroup, setActiveGroup] = useState<NavGroup | undefined>(
        activeGroupFromUrl ?? groups[0],
    );

    useEffect(() => {
        if (activeGroupFromUrl && activeGroupFromUrl !== activeGroup) {
            setActiveGroup(activeGroupFromUrl);
        }
        // Only re-sync when the route changes, not on every activeGroup update.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [activeGroupFromUrl]);

    useEffect(() => {
        if (lgAndDown && isExpanded) {
            close();
        }
        // Collapse whenever the breakpoint name changes (matches Sideblock).
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [name]);

    function handleSelectGroup(group: NavGroup) {
        setActiveGroup(group);

        if (!isExpanded) {
            open();
        }
    }

    return (
        <>
            <MainPanel
                groups={groups}
                activeGroup={activeGroup}
                onSelectGroup={handleSelectGroup}
            />
            <PrimePanel group={activeGroup} close={close} />

            {lgAndDown &&
                isExpanded &&
                createPortal(
                    <div
                        onClick={close}
                        className="fixed inset-0 z-20 bg-gray-900/50 backdrop-blur-sm transition-opacity dark:bg-black/40"
                    />,
                    document.body,
                )}
        </>
    );
}
