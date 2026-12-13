import { Head } from '@inertiajs/react';
import { UserCog } from 'lucide-react';
import SettingsSection from '@/components/settings-section';
import { pickFields, SettingsGroupForm, useSystemSettings } from '@/components/system-settings/shared';
import { edit } from '@/routes/todo-assignment';
import { Spinner } from '@tailux/components/ui';

export default function TodoAssignment() {
    const { settings, loading, refetch } = useSystemSettings();

    return (
        <>
            <Head title="Todo assignment settings" />

            <SettingsSection
                title="Todo Assignment"
                description="Control who can assign a todo to someone else, and who can be assigned one."
            >
                {loading ? (
                    <div className="flex justify-center py-8">
                        <Spinner />
                    </div>
                ) : (
                    <SettingsGroupForm
                        title="Assignable roles"
                        description="Only these roles will appear in the &quot;Assign to&quot; picker, and only members of these roles can assign a todo to anyone but themselves. Leave blank to let any signed-in user assign a todo to any other."
                        icon={UserCog}
                        tone="indigo"
                        fields={pickFields(settings.todos, ['todos.assignable_roles'])}
                        onSaved={refetch}
                    />
                )}
            </SettingsSection>
        </>
    );
}

TodoAssignment.layout = {
    breadcrumbs: [
        {
            title: 'Todo Assignment',
            href: edit(),
        },
    ],
};
