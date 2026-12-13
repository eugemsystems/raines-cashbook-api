import { Bell, Briefcase, KeyRound, LayoutDashboard, LayoutGrid, ListTodo, Settings, Shield, StickyNote, UserPlus, Users } from 'lucide-react';
import { saasSections, visibleAdminSections } from '@/layouts/tailux/admin-sections';
import { dashboard } from '@/routes';
import { cashbook as cashbookHub, index as adminIndex } from '@/routes/admin';
import { create as createUser, edit as usersIndex } from '@/routes/admin/users';
import { edit as rolesIndex } from '@/routes/admin/roles';
import { index as notificationsIndex } from '@/routes/notifications';
import { index as notesIndex } from '@/routes/notes';
import { index as settingsIndex } from '@/routes/settings';
import { index as todosIndex } from '@/routes/todos';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';
import type { User } from '@/types/auth';
import type { LucideIcon } from 'lucide-react';

/** Matches one of the boolean ability flags on the shared `auth.user` prop
 * (see UserResource) — an item with no `requiresPermission` is visible to
 * everyone. */
export type NavAbility = string;

/** A sidebar entry. `activePaths` lets one entry stay highlighted across
 * several pages that belong to it. */
export type NavEntry = NavItem & {
    requiresPermission?: string;
    /** Visible if the user holds at least one of these. */
    requiresAnyPermission?: string[];
    requiresModule?: string;
    /** Only shown while the app runs in debug mode (the shared `apiDocsEnabled` flag). */
    requiresApiDocs?: boolean;
    /** Extra visibility rule (e.g. the Admin hub shows only if one of its cards would). */
    isVisible?: (user: User | null | undefined, modules: string[] | undefined) => boolean;
    activePaths?: string[];
};

/**
 * Whether the current page belongs to a sidebar entry: its own URL or any
 * page nested under it (`/admin/users` is active on `/admin/users/create`
 * and `/admin/users/<ulid>`), or any of its declared `activePaths`.
 * Matches on whole path segments so `/settings/security` doesn't light up
 * for `/settings/security-policy`.
 */
export function isNavItemActive(item: NavEntry, currentPath: string): boolean {
    return [toUrl(item.href), ...(item.activePaths ?? [])].some((base) => {
        const path = base.startsWith('http') ? new URL(base).pathname : base;

        return currentPath === path || currentPath.startsWith(`${path}/`);
    });
}

export type NavGroup = {
    title: string;
    /** The icon shown for this whole group's rail button in the Main
     * Layout's narrow icon rail (see layouts/tailux/main-layout). */
    icon: LucideIcon;
    items: NavEntry[];
};

export const navigation: NavGroup[] = [
    {
        title: 'Main',
        icon: LayoutGrid,
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
            },
            {
                title: 'Notifications',
                href: notificationsIndex(),
                icon: Bell,
            },
            {
                title: 'Notes',
                href: notesIndex(),
                icon: StickyNote,
                requiresModule: 'notes',
            },
            {
                title: 'Todos',
                href: todosIndex(),
                icon: ListTodo,
                requiresModule: 'todos',
            },
        ],
    },
    // The Cashbook (product) back office, kept apart from the template's own Admin pages: one menu item and page each.
    {
        title: 'Cashbook',
        icon: Briefcase,
        items: [
            {
                title: 'Overview',
                href: cashbookHub(),
                icon: LayoutDashboard,
                isVisible: (user, modules) => visibleAdminSections(user, modules, true).length > 0,
            },
            ...saasSections.map(
                (s): NavEntry => ({
                    title: s.title,
                    href: s.href,
                    icon: s.icon,
                    requiresPermission: s.requiresPermission,
                    requiresModule: s.requiresModule,
                }),
            ),
        ],
    },
    {
        title: 'Settings',
        icon: Settings,
        items: [
            {
                title: 'Settings',
                href: settingsIndex(),
                icon: Settings,
            },
        ],
    },
    {
        title: 'Admin',
        icon: Shield,
        items: [
            {
                title: 'Admin',
                href: adminIndex(),
                icon: Shield,
                // Visible only while at least one hub card would be.
                isVisible: (user, modules) => visibleAdminSections(user, modules).length > 0,
            },
            {
                title: 'Users',
                href: usersIndex(),
                icon: Users,
                requiresPermission: 'core.users.view',
            },
            {
                title: 'Create User',
                href: createUser(),
                icon: UserPlus,
                requiresPermission: 'core.users.create',
            },
            {
                title: 'Roles & Permissions',
                href: rolesIndex(),
                icon: KeyRound,
                requiresPermission: 'core.roles.manage',
            },
        ],
    },
];
