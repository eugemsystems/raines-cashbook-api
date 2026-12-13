import {
    Activity,
    Bot,
    BookOpen,
    Briefcase,
    CalendarClock,
    Coins,
    Clock,
    DatabaseBackup,
    HeartPulse,
    Images,
    KeyRound,
    Layers,
    LifeBuoy,
    Code2,
    Network,
    ScrollText,
    Users,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ActionTone } from '@/components/action-icon';
import { userCan } from '@/lib/permissions';
import { edit as editAdminUsers } from '@/routes/admin/users';
import { index as allCashbooks } from '@/routes/admin/cashbooks';
import { edit as editAi } from '@/routes/admin/ai';
import { edit as editAuditLog } from '@/routes/admin/audit-log';
import { edit as editFxRates } from '@/routes/admin/fx-rates';
import { index as supportInbox } from '@/routes/admin/support';
import { edit as siteScripts } from '@/routes/admin/site-scripts';
import { edit as editBackupsDashboard } from '@/routes/admin/backups';
import { edit as editElevations } from '@/routes/admin/elevations';
import { edit as editHealthDashboard } from '@/routes/admin/health';
import { edit as editIpAllowlist } from '@/routes/admin/ip-allowlist';
import { edit as editMaintenanceDashboard } from '@/routes/admin/maintenance';
import { edit as editMediaDashboard } from '@/routes/admin/media';
import { edit as editMonitoringDashboard } from '@/routes/admin/monitoring';
import { edit as editQueuesDashboard } from '@/routes/admin/queues';
import { edit as editRoles } from '@/routes/admin/roles';
import { edit as editScheduledTasksDashboard } from '@/routes/admin/scheduled-tasks';
import type { User } from '@/types/auth';
import type { NavItem } from '@/types';

export type AdminSection = {
    title: string;
    description: string;
    href: NavItem['href'];
    icon: LucideIcon;
    tone: ActionTone;
    requiresPermission: string;
    requiresModule?: string;
    /** Belongs to the Cashbook menu group instead of the template's Admin group. */
    saas?: boolean;
};

/** Every back-office page, in display order. One source for both hubs (/admin and /admin/cashbook) and the sidebar. */
export const adminSections: AdminSection[] = [
    { title: 'Users', description: 'Create, edit, suspend and manage user accounts.', href: editAdminUsers(), icon: Users, tone: 'success', requiresPermission: 'core.users.view' },
    { title: 'Roles & Permissions', description: 'Define roles and control what each one can do.', href: editRoles(), icon: KeyRound, tone: 'purple', requiresPermission: 'core.roles.manage' },
    { title: 'Audit Log', description: 'Review a trail of who did what and when.', href: editAuditLog(), icon: ScrollText, tone: 'indigo', requiresPermission: 'core.audit.view' },
    { title: 'System Health', description: 'Check the status of the database, cache and queue.', href: editHealthDashboard(), icon: HeartPulse, tone: 'teal', requiresPermission: 'health.dashboard.view', requiresModule: 'health' },
    { title: 'Monitoring', description: 'Track application performance and errors.', href: editMonitoringDashboard(), icon: Activity, tone: 'rose', requiresPermission: 'monitoring.dashboard.view', requiresModule: 'monitoring' },
    { title: 'Queues', description: 'Watch background jobs and retry failed ones.', href: editQueuesDashboard(), icon: Layers, tone: 'cyan', requiresPermission: 'queue-monitoring.dashboard.view', requiresModule: 'queue-monitoring' },
    { title: 'Scheduled Tasks', description: 'See scheduled jobs and run them on demand.', href: editScheduledTasksDashboard(), icon: CalendarClock, tone: 'teal', requiresPermission: 'schedule-monitoring.dashboard.view', requiresModule: 'schedule-monitoring' },
    { title: 'Backups', description: 'Create, download and restore application backups.', href: editBackupsDashboard(), icon: DatabaseBackup, tone: 'info', requiresPermission: 'backups.dashboard.view', requiresModule: 'backups' },
    { title: 'Media Library', description: 'Browse and manage all uploaded files.', href: editMediaDashboard(), icon: Images, tone: 'pink', requiresPermission: 'media.library.view', requiresModule: 'media' },
    { title: 'Maintenance', description: 'Put the site into or out of maintenance mode.', href: editMaintenanceDashboard(), icon: Wrench, tone: 'orange', requiresPermission: 'maintenance.status.toggle', requiresModule: 'maintenance' },
    { title: 'Elevated Access', description: 'Grant and revoke temporary elevated permissions.', href: editElevations(), icon: Clock, tone: 'warning', requiresPermission: 'core.elevations.manage' },
    { title: 'IP Allowlist', description: 'Restrict admin access to trusted IP addresses.', href: editIpAllowlist(), icon: Network, tone: 'orange', requiresPermission: 'core.ip_allowlist.manage' },
    { title: 'All Cashbooks', description: 'View every business\'s cashbooks and amend their entries.', href: allCashbooks(), icon: BookOpen, tone: 'primary', requiresPermission: 'cashbooks.admin.view', requiresModule: 'cashbooks', saas: true },
    { title: 'Support', description: 'Answer customer support tickets.', href: supportInbox(), icon: LifeBuoy, tone: 'info', requiresPermission: 'support.tickets.manage', requiresModule: 'support', saas: true },
    { title: 'Exchange Rates', description: 'Manage the currency exchange rates used for conversions.', href: editFxRates(), icon: Coins, tone: 'success', requiresPermission: 'insights.fx.manage', requiresModule: 'insights', saas: true },
    { title: 'AI Assistant', description: 'Set up the AI provider and keys behind Ask AI.', href: editAi(), icon: Bot, tone: 'purple', requiresPermission: 'coach.settings.manage', requiresModule: 'coach', saas: true },
    { title: 'Site Scripts', description: 'Add tracking or chat scripts to the website.', href: siteScripts(), icon: Code2, tone: 'indigo', requiresPermission: 'core.site_scripts.manage', saas: true },
];

/** The Cashbook sections: shown in their own sidebar group, not under the template's Admin group. */
export const saasSections: AdminSection[] = adminSections.filter((s) => s.saas);

/**
 * The cards this user may see: they hold the page's permission and its module is on.
 * `saas` picks the Cashbook pages; otherwise only the template's own Admin pages.
 */
export function visibleAdminSections(user: User | null | undefined, modules: string[] | undefined, saas = false): AdminSection[] {
    return adminSections.filter(
        (s) => Boolean(s.saas) === saas && (!s.requiresModule || (modules ?? []).includes(s.requiresModule)) && userCan(user, s.requiresPermission),
    );
}
