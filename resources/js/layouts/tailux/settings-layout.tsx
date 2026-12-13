import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    Blocks,
    CalendarClock,
    DatabaseBackup,
    FileCheck2,
    FileCode2,
    HeartPulse,
    Image,
    Images,
    LogIn,
    Mail,
    MessageSquare,
    Palette,
    ScrollText,
    ShieldCheck,
    Table2,
    UserCog,
    UserRound,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { ICON_CHIP_TONES } from '@/components/action-icon';
import type { ActionTone } from '@/components/action-icon';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { navItemVisible } from '@/lib/permissions';
import { edit as editApiDocs } from '@/routes/api-docs';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editBackups } from '@/routes/backups';
import { edit as editBranding } from '@/routes/branding';
import { edit as editCommunications } from '@/routes/communications';
import { edit as editCompliance } from '@/routes/compliance';
import { edit as editHealth } from '@/routes/health';
import { edit as editMail } from '@/routes/mail';
import { edit as editMaintenance } from '@/routes/maintenance';
import { edit as editMedia } from '@/routes/media';
import { edit as editModules } from '@/routes/modules';
import { edit as editMonitoring } from '@/routes/monitoring';
import { edit as editProfile } from '@/routes/profile';
import { edit as editScheduledTasks } from '@/routes/scheduled-tasks';
import { edit as editSecurity } from '@/routes/security';
import { edit as editSecurityPolicy } from '@/routes/security-policy';
import { edit as editSignIn } from '@/routes/sign-in';
import { edit as editTables } from '@/routes/tables';
import { edit as editTodoAssignment } from '@/routes/todo-assignment';
import type { NavItem } from '@/types';
import { Card } from '@tailux/components/ui';

type SettingsLink = NavItem & {
    tone: ActionTone;
    requiresPermission?: string;
    requiresApiDocs?: boolean;
    requiresModule?: string;
};

const ACCOUNT_LINKS: SettingsLink[] = [
    { title: 'Profile', href: editProfile(), icon: UserRound, tone: 'primary' },
    { title: 'Security', href: editSecurity(), icon: ShieldCheck, tone: 'danger' },
    { title: 'Appearance', href: editAppearance(), icon: Palette, tone: 'purple' },
];

const SYSTEM_LINKS: SettingsLink[] = [
    { title: 'Branding', href: editBranding(), icon: Image, tone: 'pink', requiresPermission: 'core.branding.manage' },
    { title: 'Mail', href: editMail(), icon: Mail, tone: 'info', requiresPermission: 'core.mail.manage' },
    { title: 'Sign-in & Bot Protection', href: editSignIn(), icon: LogIn, tone: 'orange', requiresPermission: 'core.sign_in.manage' },
    { title: 'Compliance', href: editCompliance(), icon: ScrollText, tone: 'teal', requiresPermission: 'core.compliance.manage' },
    { title: 'Security Policy', href: editSecurityPolicy(), icon: FileCheck2, tone: 'rose', requiresPermission: 'core.security_policy.manage' },
    { title: 'Modules', href: editModules(), icon: Blocks, tone: 'indigo', requiresPermission: 'core.modules.manage' },
    { title: 'Data tables', href: editTables(), icon: Table2, tone: 'cyan', requiresPermission: 'core.tables.manage' },
    { title: 'Communications', href: editCommunications(), icon: MessageSquare, tone: 'success', requiresPermission: 'core.communications.manage' },
    { title: 'Todo Assignment', href: editTodoAssignment(), icon: UserCog, tone: 'indigo', requiresPermission: 'todos.settings.manage', requiresModule: 'todos' },
    { title: 'System Health', href: editHealth(), icon: HeartPulse, tone: 'teal', requiresPermission: 'health.settings.manage', requiresModule: 'health' },
    { title: 'Maintenance', href: editMaintenance(), icon: Wrench, tone: 'orange', requiresPermission: 'maintenance.status.toggle', requiresModule: 'maintenance' },
    { title: 'Backups', href: editBackups(), icon: DatabaseBackup, tone: 'cyan', requiresPermission: 'backups.settings.manage', requiresModule: 'backups' },
    { title: 'Scheduled Tasks', href: editScheduledTasks(), icon: CalendarClock, tone: 'purple', requiresPermission: 'schedule-monitoring.settings.manage', requiresModule: 'schedule-monitoring' },
    { title: 'Monitoring', href: editMonitoring(), icon: Activity, tone: 'primary', requiresPermission: 'monitoring.settings.manage', requiresModule: 'monitoring' },
    { title: 'Media Library', href: editMedia(), icon: Images, tone: 'pink', requiresPermission: 'media.settings.manage', requiresModule: 'media' },
    { title: 'API Documentation', href: editApiDocs(), icon: FileCode2, tone: 'neutral', requiresPermission: 'core.communications.manage', requiresApiDocs: true },
];

/**
 * Every settings/* page (including the hub itself) shares this shell: a
 * compact, icon-led list of every settings page on the left — sticky, so it
 * stays in place while the active page's own content scrolls on the right —
 * and that page's content in a card beside it. Replaces having all of these
 * as separate sidebar entries, which stopped being usable once enough
 * modules each added their own settings page.
 */
export default function TailuxSettingsLayout({ children }: PropsWithChildren) {
    const { auth, modules, apiDocsEnabled } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();

    const accountLinks = ACCOUNT_LINKS.filter((link) => navItemVisible(link, auth.user, modules, apiDocsEnabled));
    const systemLinks = SYSTEM_LINKS.filter((link) => navItemVisible(link, auth.user, modules, apiDocsEnabled));

    return (
        <div className="mx-auto grid w-full max-w-6xl grid-cols-1 items-start gap-6 lg:grid-cols-[17rem_1fr]">
            <Card className="p-2 lg:sticky lg:top-[81px]">
                <p className="dark:text-dark-400 px-2 pt-1.5 pb-0.5 text-[0.65rem] font-semibold tracking-wider text-gray-400 uppercase">
                    Account
                </p>
                <nav className="flex flex-col">
                    {accountLinks.map((link) => (
                        <SettingsNavLink key={link.title} link={link} active={isCurrentUrl(link.href)} />
                    ))}
                </nav>

                {systemLinks.length > 0 && (
                    <>
                        <p className="dark:text-dark-400 px-2 pt-2 pb-0.5 text-[0.65rem] font-semibold tracking-wider text-gray-400 uppercase">
                            System
                        </p>
                        <nav className="flex flex-col">
                            {systemLinks.map((link) => (
                                <SettingsNavLink key={link.title} link={link} active={isCurrentUrl(link.href)} />
                            ))}
                        </nav>
                    </>
                )}
            </Card>

            <Card className="w-full p-4 sm:px-5">{children}</Card>
        </div>
    );
}

function SettingsNavLink({ link, active }: { link: SettingsLink; active: boolean }) {
    const Icon = link.icon as LucideIcon;

    return (
        <Link
            href={link.href}
            className={`group flex items-center gap-2 rounded-md px-2 py-1 transition-colors ${
                active
                    ? 'bg-primary-50 dark:bg-primary-500/10'
                    : 'hover:bg-gray-100 dark:hover:bg-dark-600'
            }`}
        >
            <span className={`flex size-6 shrink-0 items-center justify-center rounded-md ${ICON_CHIP_TONES[link.tone]}`}>
                <Icon className="size-3" aria-hidden />
            </span>
            <span
                className={`truncate text-[0.8rem] leading-tight font-medium ${
                    active
                        ? 'text-primary-700 dark:text-primary-400'
                        : 'dark:text-dark-100 text-gray-700 group-hover:text-gray-900 dark:group-hover:text-dark-50'
                }`}
            >
                {link.title}
            </span>
        </Link>
    );
}
