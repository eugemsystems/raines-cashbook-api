import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Briefcase } from 'lucide-react';
import SectionCards from '@/components/section-cards';
import { visibleAdminSections } from '@/layouts/tailux/admin-sections';
import { cashbook, index } from '@/routes/admin';
import { Card } from '@tailux/components/ui';

export default function AdminHub() {
    const { auth, modules } = usePage().props;

    return (
        <>
            <Head title="Admin" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Admin</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Manage users, monitor the system and configure access.</p>
                </div>

                {visibleAdminSections(auth.user, modules, true).length > 0 && (
                    <Link href={cashbook()} className="group block outline-hidden">
                        <Card className="ring-primary-500/30 flex items-center gap-4 p-5 ring-1 transition-all group-hover:shadow-md group-focus-visible:ring-2">
                            <span className="bg-primary-600/10 text-primary-600 dark:text-primary-400 flex size-12 shrink-0 items-center justify-center rounded-xl">
                                <Briefcase className="size-6" aria-hidden />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="dark:text-dark-100 block text-sm font-semibold text-gray-800">Cashbook pages have their own menu</span>
                                <span className="dark:text-dark-300 mt-0.5 block text-xs text-gray-500">
                                    {visibleAdminSections(auth.user, modules, true).map((section) => section.title).join(' · ')}
                                </span>
                            </span>
                            <ArrowRight className="size-5 shrink-0" aria-hidden />
                        </Card>
                    </Link>
                )}

                <SectionCards sections={visibleAdminSections(auth.user, modules)} />
            </div>
        </>
    );
}

AdminHub.layout = {
    breadcrumbs: [{ title: 'Admin', href: index() }],
};
