import { Calendar, Pencil, Star, Trash2 } from 'lucide-react';
import clsx from 'clsx';
import type { Todo, TodoCategory, TodoPriority } from '@/components/todos/types';
import { Avatar, Badge } from '@tailux/components/ui';

const PRIORITY_COLOR: Record<TodoPriority, 'error' | 'warning' | 'neutral'> = {
    high: 'error',
    medium: 'warning',
    low: 'neutral',
};

const CATEGORY_COLOR: Record<TodoCategory, 'info' | 'primary' | 'error' | 'neutral'> = {
    personal: 'info',
    work: 'primary',
    important: 'error',
    someday: 'neutral',
};

const CATEGORY_LABEL: Record<TodoCategory, string> = {
    personal: 'Personal',
    work: 'Work',
    important: 'Important',
    someday: 'Someday',
};

export function TodoRow({
    todo,
    onToggleComplete,
    onToggleFavorite,
    onEdit,
    onDelete,
}: {
    todo: Todo;
    onToggleComplete: () => void;
    onToggleFavorite: () => void;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const completed = todo.status === 'completed';
    const overdue = !completed && !!todo.due_date && todo.due_date < new Date().toISOString().slice(0, 10);

    return (
        <li className="flex items-start gap-3 py-3">
            <button
                type="button"
                title={completed ? 'Mark as pending' : 'Mark as complete'}
                onClick={onToggleComplete}
                className={clsx(
                    'mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full border-2 transition-colors',
                    completed
                        ? 'border-success bg-success text-white'
                        : 'dark:border-dark-400 border-gray-300 hover:border-primary-500',
                )}
            >
                {completed && (
                    <svg viewBox="0 0 24 24" className="size-3" fill="none" stroke="currentColor" strokeWidth={3}>
                        <path d="M5 13l4 4L19 7" strokeLinecap="round" strokeLinejoin="round" />
                    </svg>
                )}
            </button>

            <div className="min-w-0 flex-1">
                <div className="flex flex-wrap items-center gap-2">
                    <span
                        className={clsx(
                            'text-sm font-medium',
                            completed
                                ? 'text-gray-400 line-through dark:text-dark-400'
                                : 'dark:text-dark-100 text-gray-800',
                        )}
                    >
                        {todo.title}
                    </span>
                    <Badge color={CATEGORY_COLOR[todo.category]} variant="soft" className="text-[0.65rem]">
                        {CATEGORY_LABEL[todo.category]}
                    </Badge>
                    {todo.priority !== 'low' && (
                        <Badge color={PRIORITY_COLOR[todo.priority]} variant="outlined" className="text-[0.65rem] capitalize">
                            {todo.priority}
                        </Badge>
                    )}
                </div>

                {todo.description && (
                    <p className="dark:text-dark-300 mt-0.5 truncate text-xs text-gray-500">{todo.description}</p>
                )}

                <div className="dark:text-dark-300 mt-1.5 flex flex-wrap items-center gap-3 text-xs text-gray-500">
                    {todo.due_date && (
                        <span className={clsx('flex items-center gap-1', overdue && 'text-error font-medium')}>
                            <Calendar className="size-3.5" />
                            {new Date(todo.due_date).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })}
                            {overdue && ' (overdue)'}
                        </span>
                    )}
                    {todo.assignee && (
                        <span className="flex items-center gap-1.5">
                            <Avatar size={4} src={todo.assignee.avatar_url} name={todo.assignee.name} initialColor="auto" />
                            {todo.is_creator && !todo.is_assignee ? `Assigned to ${todo.assignee.name}` : todo.assignee.name}
                        </span>
                    )}
                    {!todo.is_creator && (
                        <span className="flex items-center gap-1.5">
                            <Avatar size={4} src={todo.creator.avatar_url} name={todo.creator.name} initialColor="auto" />
                            From {todo.creator.name}
                        </span>
                    )}
                </div>
            </div>

            <div className="flex shrink-0 items-center gap-0.5">
                <button
                    type="button"
                    title={todo.is_favorite ? 'Remove from favorites' : 'Add to favorites'}
                    onClick={onToggleFavorite}
                    className="dark:hover:bg-dark-600 flex size-7 items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 hover:text-amber-500"
                >
                    <Star className={clsx('size-4', todo.is_favorite && 'fill-amber-400 text-amber-400')} />
                </button>
                {todo.is_creator && (
                    <>
                        <button
                            type="button"
                            title="Edit todo"
                            onClick={onEdit}
                            className="dark:text-dark-300 dark:hover:bg-dark-600 flex size-7 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100"
                        >
                            <Pencil className="size-3.5" />
                        </button>
                        <button
                            type="button"
                            title="Delete todo"
                            onClick={onDelete}
                            className="dark:text-dark-300 dark:hover:bg-dark-600 flex size-7 items-center justify-center rounded-md text-gray-500 hover:bg-gray-100"
                        >
                            <Trash2 className="size-3.5" />
                        </button>
                    </>
                )}
            </div>
        </li>
    );
}
