import { useMemo, useState } from 'react';
import { Trash2 } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxOption } from '@/components/ui/combobox';
import { TODO_CATEGORIES, TODO_PRIORITIES } from '@/components/todos/types';
import type { Todo, TodoCategory, TodoInput, TodoPriority, TodoUser } from '@/components/todos/types';
import { Avatar, Button, Input, Select, Spinner, Textarea } from '@tailux/components/ui';

export function TodoDialog({
    todo,
    assignableUsers,
    open,
    onOpenChange,
    onSave,
    onDelete,
}: {
    todo: Todo | null;
    assignableUsers: TodoUser[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSave: (input: TodoInput) => Promise<void>;
    onDelete?: () => Promise<void>;
}) {
    const [title, setTitle] = useState(todo?.title ?? '');
    const [description, setDescription] = useState(todo?.description ?? '');
    const [category, setCategory] = useState<TodoCategory>(todo?.category ?? 'personal');
    const [priority, setPriority] = useState<TodoPriority>(todo?.priority ?? 'medium');
    const [dueDate, setDueDate] = useState(todo?.due_date ?? '');
    const [assignedTo, setAssignedTo] = useState<string>(todo?.assignee ? String(todo.assignee.id) : '');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const assigneeOptions = useMemo<ComboboxOption[]>(
        () => [
            { value: '', label: 'Myself' },
            ...assignableUsers.map((user) => ({
                value: String(user.id),
                label: user.name,
                icon: <Avatar size={5} src={user.avatar_url} name={user.name} initialColor="auto" />,
            })),
        ],
        [assignableUsers],
    );

    const [openedFor, setOpenedFor] = useState(todo?.id ?? null);
    if (open && openedFor !== (todo?.id ?? null)) {
        setOpenedFor(todo?.id ?? null);
        setTitle(todo?.title ?? '');
        setDescription(todo?.description ?? '');
        setCategory(todo?.category ?? 'personal');
        setPriority(todo?.priority ?? 'medium');
        setDueDate(todo?.due_date ?? '');
        setAssignedTo(todo?.assignee ? String(todo.assignee.id) : '');
    }

    async function handleSave() {
        if (!title.trim()) {
            setError('Title is required.');
            return;
        }

        setSaving(true);
        setError(null);

        try {
            await onSave({
                title: title.trim(),
                description: description || null,
                category,
                priority,
                due_date: dueDate || null,
                assigned_to: assignedTo ? Number(assignedTo) : null,
            });
            onOpenChange(false);
        } finally {
            setSaving(false);
        }
    }

    async function handleDelete() {
        if (!onDelete) {
            return;
        }

        setSaving(true);

        try {
            await onDelete();
            onOpenChange(false);
        } finally {
            setSaving(false);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{todo ? 'Edit todo' : 'New todo'}</DialogTitle>
                </DialogHeader>

                <div className="space-y-3">
                    <Input
                        label="Title"
                        placeholder="What needs to be done?"
                        value={title}
                        onChange={(e) => setTitle(e.target.value)}
                        error={error ?? undefined}
                    />

                    <Textarea
                        label="Description (optional)"
                        rows={3}
                        placeholder="Any extra detail…"
                        value={description}
                        onChange={(e) => setDescription(e.target.value)}
                    />

                    <div className="grid grid-cols-2 gap-3">
                        <Select
                            label="Category"
                            data={TODO_CATEGORIES}
                            value={category}
                            onChange={(e) => setCategory(e.target.value as TodoCategory)}
                        />
                        <Select
                            label="Priority"
                            data={TODO_PRIORITIES}
                            value={priority}
                            onChange={(e) => setPriority(e.target.value as TodoPriority)}
                        />
                    </div>

                    <div className="grid grid-cols-2 gap-3">
                        <Input
                            type="date"
                            label="Due date (optional)"
                            value={dueDate}
                            onChange={(e) => setDueDate(e.target.value)}
                        />
                        <Combobox
                            label="Assign to"
                            options={assigneeOptions}
                            value={assignedTo}
                            onChange={setAssignedTo}
                            searchPlaceholder="Search people…"
                            emptyMessage="No one matches."
                        />
                    </div>
                </div>

                <DialogFooter className="items-center sm:justify-between">
                    {onDelete ? (
                        <Button type="button" variant="outlined" color="error" className="gap-1.5" disabled={saving} onClick={handleDelete}>
                            <Trash2 className="size-4" />
                            Delete
                        </Button>
                    ) : (
                        <span />
                    )}

                    <Button type="button" color="primary" disabled={saving} onClick={handleSave}>
                        {saving && <Spinner className="size-4" />}
                        Save
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
