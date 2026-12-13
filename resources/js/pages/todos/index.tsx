import { Head } from '@inertiajs/react';
import { ListTodo, Plus, Star } from 'lucide-react';
import { useMemo, useState } from 'react';
import clsx from 'clsx';
import { TodoDialog } from '@/components/todos/todo-dialog';
import { TodoRow } from '@/components/todos/todo-row';
import { TODO_CATEGORIES } from '@/components/todos/types';
import type { Todo, TodoCategory } from '@/components/todos/types';
import { useTodos } from '@/components/todos/use-todos';
import { Button, Card, Spinner } from '@tailux/components/ui';

type Filter = 'all' | 'favorites' | TodoCategory;

export default function TodosIndex() {
    const { todos, assignableUsers, loading, createTodo, updateTodo, quickUpdateTodo, deleteTodo } = useTodos();
    const [filter, setFilter] = useState<Filter>('all');
    const [editing, setEditing] = useState<Todo | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);

    const filtered = useMemo(() => {
        if (filter === 'all') {
            return todos;
        }

        if (filter === 'favorites') {
            return todos.filter((todo) => todo.is_favorite);
        }

        return todos.filter((todo) => todo.category === filter);
    }, [todos, filter]);

    const stats = useMemo(
        () => ({
            total: todos.length,
            completed: todos.filter((todo) => todo.status === 'completed').length,
            overdue: todos.filter(
                (todo) => todo.status !== 'completed' && todo.due_date && todo.due_date < new Date().toISOString().slice(0, 10),
            ).length,
        }),
        [todos],
    );

    function openNew() {
        setEditing(null);
        setDialogOpen(true);
    }

    function openEdit(todo: Todo) {
        setEditing(todo);
        setDialogOpen(true);
    }

    async function handleSave(input: Parameters<typeof createTodo>[0]) {
        if (editing) {
            await updateTodo(editing.id, input);
        } else {
            await createTodo(input);
        }
    }

    const tabs: { value: Filter; label: string }[] = [
        { value: 'all', label: 'All' },
        ...TODO_CATEGORIES,
        { value: 'favorites', label: 'Favorites' },
    ];

    return (
        <>
            <Head title="Todos" />

            <div className="flex items-center justify-between gap-4">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Todos</h1>
                    <p className="dark:text-dark-300 text-sm text-gray-500">
                        Personal and assigned to-dos, organized by category and priority.
                    </p>
                </div>

                <Button color="primary" className="gap-1.5" onClick={openNew}>
                    <Plus className="size-4" />
                    New todo
                </Button>
            </div>

            <div className="mt-4 grid grid-cols-3 gap-3 sm:max-w-md">
                <Card className="p-3 text-center">
                    <p className="dark:text-dark-100 text-lg font-semibold text-gray-800">{stats.total}</p>
                    <p className="dark:text-dark-300 text-xs text-gray-500">Total</p>
                </Card>
                <Card className="p-3 text-center">
                    <p className="text-success text-lg font-semibold">{stats.completed}</p>
                    <p className="dark:text-dark-300 text-xs text-gray-500">Completed</p>
                </Card>
                <Card className="p-3 text-center">
                    <p className="text-error text-lg font-semibold">{stats.overdue}</p>
                    <p className="dark:text-dark-300 text-xs text-gray-500">Overdue</p>
                </Card>
            </div>

            <div className="mt-5 flex flex-wrap gap-1.5">
                {tabs.map((tab) => (
                    <button
                        key={tab.value}
                        type="button"
                        onClick={() => setFilter(tab.value)}
                        className={clsx(
                            'flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-medium transition-colors',
                            filter === tab.value
                                ? 'bg-primary-600 text-white'
                                : 'dark:bg-dark-600 dark:text-dark-200 dark:hover:bg-dark-500 bg-gray-100 text-gray-600 hover:bg-gray-200',
                        )}
                    >
                        {tab.value === 'favorites' && <Star className="size-3" />}
                        {tab.label}
                    </button>
                ))}
            </div>

            <Card className="mt-4 p-2">
                {loading ? (
                    <div className="flex justify-center py-16">
                        <Spinner />
                    </div>
                ) : filtered.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 py-16 text-center">
                        <ListTodo className="dark:text-dark-400 size-8 text-gray-400" />
                        <p className="dark:text-dark-300 text-sm text-gray-500">Nothing here yet.</p>
                    </div>
                ) : (
                    <ul className="divide-y divide-gray-100 px-2 dark:divide-dark-600">
                        {filtered.map((todo) => (
                            <TodoRow
                                key={todo.id}
                                todo={todo}
                                onToggleComplete={() =>
                                    void quickUpdateTodo(todo.id, { status: todo.status === 'completed' ? 'pending' : 'completed' })
                                }
                                onToggleFavorite={() => void quickUpdateTodo(todo.id, { is_favorite: !todo.is_favorite })}
                                onEdit={() => openEdit(todo)}
                                onDelete={() => void deleteTodo(todo.id)}
                            />
                        ))}
                    </ul>
                )}
            </Card>

            <TodoDialog
                todo={editing}
                assignableUsers={assignableUsers}
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                onSave={handleSave}
                onDelete={editing ? () => deleteTodo(editing.id) : undefined}
            />
        </>
    );
}
