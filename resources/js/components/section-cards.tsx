import { Link } from '@inertiajs/react';
import clsx from 'clsx';
import { ICON_CHIP_TONES } from '@/components/action-icon';
import type { AdminSection } from '@/layouts/tailux/admin-sections';
import { Card } from '@tailux/components/ui';

/** The clickable cards on a back-office hub page. */
export default function SectionCards({ sections }: { sections: AdminSection[] }) {
    return (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            {sections.map((section) => (
                <Link key={section.title} href={section.href} className="group block outline-hidden">
                    <Card className="flex items-center gap-4 p-5 transition-all duration-200 group-hover:-translate-y-0.5 group-hover:shadow-md group-focus-visible:ring-2 group-focus-visible:ring-primary-500/40">
                        <span className={clsx('flex size-12 shrink-0 items-center justify-center rounded-xl', ICON_CHIP_TONES[section.tone])}>
                            <section.icon className="size-6" aria-hidden />
                        </span>
                        <span className="min-w-0">
                            <span className="dark:text-dark-100 block text-sm font-semibold text-gray-800">{section.title}</span>
                            <span className="dark:text-dark-300 mt-0.5 block text-xs text-gray-500">{section.description}</span>
                        </span>
                    </Card>
                </Link>
            ))}
        </div>
    );
}
