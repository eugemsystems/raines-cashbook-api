import { Head, usePage } from '@inertiajs/react';
import SectionCards from '@/components/section-cards';
import { visibleAdminSections } from '@/layouts/tailux/admin-sections';
import { cashbook } from '@/routes/admin';

export default function CashbookHub() {
    const { auth, modules } = usePage().props;

    return (
        <>
            <Head title="Cashbook" />

            <div className="space-y-6">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Cashbook</h1>
                    <p className="dark:text-dark-300 mt-1 text-sm text-gray-500">Support, exchange rates, AI and more.</p>
                </div>

                <SectionCards sections={visibleAdminSections(auth.user, modules, true)} />
            </div>
        </>
    );
}

CashbookHub.layout = {
    breadcrumbs: [{ title: 'Cashbook', href: cashbook() }],
};
