import type { User } from '@/types/auth';

import type { NavItem } from '@/types';

/** Whether the signed-in user effectively holds a `core.*` (or module) permission. */
export function userCan(user: User | null | undefined, permission: string): boolean {
    return user?.permissions?.includes(permission) ?? false;
}

/**
 * Whether a module is switched on — `modules` is the shared Inertia prop of
 * enabled module keys. Used outside nav items too, e.g. by a reusable
 * component (like the media upload widget) that must feature-detect its own
 * module before rendering an upload control, per the kit's module contract:
 * a disabled module's functionality must degrade gracefully, not error.
 */
export function isModuleEnabled(modules: string[] | undefined, key: string): boolean {
    return (modules ?? []).includes(key);
}

/**
 * A nav item shows only if the user holds its permission AND the module it
 * belongs to (if any) is switched on — `modules` is the shared Inertia prop
 * of enabled module keys. `apiDocsEnabled` is the shared `app.debug` flag —
 * an item marked `requiresApiDocs` only shows while the app runs in debug.
 */
export function navItemVisible(
    item: NavItem & {
        requiresPermission?: string;
        requiresAnyPermission?: string[];
        requiresModule?: string;
        requiresApiDocs?: boolean;
        isVisible?: (user: User | null | undefined, modules: string[] | undefined) => boolean;
    },
    user: User | null | undefined,
    modules: string[] | undefined,
    apiDocsEnabled?: boolean,
): boolean {
    if (item.isVisible && !item.isVisible(user, modules)) {
        return false;
    }

    if (item.requiresApiDocs && !apiDocsEnabled) {
        return false;
    }

    if (item.requiresModule && !(modules ?? []).includes(item.requiresModule)) {
        return false;
    }

    if (item.requiresAnyPermission && !item.requiresAnyPermission.some((permission) => userCan(user, permission))) {
        return false;
    }

    return !item.requiresPermission || userCan(user, item.requiresPermission);
}
