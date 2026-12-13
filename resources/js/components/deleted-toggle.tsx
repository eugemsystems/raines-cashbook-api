import { ArchiveRestore } from 'lucide-react';
import { Button } from '@tailux/components/ui';

/**
 * "Active | Deleted" switch shared by every list that supports soft
 * deletes — the Deleted view is where a removed item can be restored.
 */
export function DeletedToggle({
    showDeleted,
    onChange,
}: {
    showDeleted: boolean;
    onChange: (showDeleted: boolean) => void;
}) {
    return (
        <div className="flex gap-2">
            <Button
                className="h-8 px-3 text-sm"
                variant={showDeleted ? 'flat' : 'filled'}
                color={showDeleted ? undefined : 'primary'}
                onClick={() => onChange(false)}
            >
                Active
            </Button>
            <Button
                className="h-8 gap-1.5 px-3 text-sm"
                variant={showDeleted ? 'filled' : 'flat'}
                color={showDeleted ? 'primary' : undefined}
                onClick={() => onChange(true)}
            >
                <ArchiveRestore className="size-4" />
                Deleted
            </Button>
        </div>
    );
}
