import { Head, usePage } from '@inertiajs/react';
import SettingsSection from '@/components/settings-section';
import { edit } from '@/routes/api-docs';

export default function ApiDocs() {
    const { apiDocsEnabled } = usePage().props;

    return (
        <>
            <Head title="API documentation" />

            <SettingsSection
                title="API Documentation"
                description="Interactive reference for every /api/v1 endpoint, generated from resources/openapi/openapi.yaml. Only available while the app runs in debug mode."
            >
                {apiDocsEnabled ? (
                    <a
                        href="/api/documentation"
                        target="_blank"
                        rel="noreferrer"
                        className="text-primary-600 dark:text-primary-400 mt-2 inline-block text-sm font-medium hover:underline"
                    >
                        Open API documentation →
                    </a>
                ) : (
                    <p className="dark:text-dark-300 mt-2 text-sm text-gray-500">
                        Not available — the app isn&apos;t running in debug mode.
                    </p>
                )}
            </SettingsSection>
        </>
    );
}

ApiDocs.layout = {
    breadcrumbs: [
        {
            title: 'API Documentation',
            href: edit(),
        },
    ],
};
