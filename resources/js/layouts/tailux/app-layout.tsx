import { usePage } from '@inertiajs/react';
import { BreakpointProvider } from '@tailux/app/contexts/breakpoint/Provider';
import { SidebarProvider } from '@tailux/app/contexts/sidebar/Provider';
import { useThemeContext } from '@tailux/app/contexts/theme/context';
import { ThemeProvider } from '@tailux/app/contexts/theme/Provider';
import AppToaster from '@/components/app-toaster';
import ImpersonationBanner from '@/components/impersonation-banner';
import { NotesProvider } from '@/components/notes/notes-provider';
import { NotesOverlay } from '@/components/notes/notes-overlay';
import Header from '@/layouts/tailux/header';
import MainLayoutSidebar from '@/layouts/tailux/main-layout/sidebar';
import Sidebar from '@/layouts/tailux/sidebar';
import type { BreadcrumbItem } from '@/types';

/**
 * The Tailux theme's two switchable app shells (demots/src/app/layouts) —
 * Sideblock's single grouped sidebar, or Main Layout's icon rail + flyout
 * panel — chosen per-user via theme.themeLayout (Appearance settings' own
 * "Layout" picker, seeded per-role by an admin, see useBrandLogo/ThemeProvider).
 */
function AppLayoutContent({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { themeLayout } = useThemeContext();

    return (
        <NotesProvider>
            <AppToaster />
            <ImpersonationBanner />
            <Header breadcrumbs={breadcrumbs} />
            <main className="main-content transition-content grid flex-1 grid-cols-1 content-start p-4 sm:p-6">
                {children}
            </main>
            {themeLayout === 'main-layout' ? <MainLayoutSidebar /> : <Sidebar />}
            <NotesOverlay />
        </NotesProvider>
    );
}

export default function TailuxAppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: React.ReactNode;
}) {
    const { defaultLayout } = usePage().props;

    return (
        <ThemeProvider defaultLayout={defaultLayout}>
            <BreakpointProvider>
                <SidebarProvider>
                    <AppLayoutContent breadcrumbs={breadcrumbs}>
                        {children}
                    </AppLayoutContent>
                </SidebarProvider>
            </BreakpointProvider>
        </ThemeProvider>
    );
}
