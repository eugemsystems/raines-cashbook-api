import { useCallback, useEffect, useState } from 'react';
import { api } from '@/lib/api';
import type { Todo, TodoInput, TodoQuickInput, TodoUser } from '@/components/todos/types';

/**
 * Page-scoped data for /todos — unlike Notes, todos have no floating
 * overlay, so there's no need to share this beyond the one page that uses
 * it.
 */
export function useTodos() {
    const [todos, setTodos] = useState<Todo[]>([]);
    const [assignableUsers, setAssignableUsers] = useState<TodoUser[]>([]);
    const [loading, setLoading] = useState(true);

    const fetchTodos = useCallback(async () => {
        const { data } = await api.get<{ data: Todo[] }>('/todos', { silent: true });
        setTodos(data);
    }, []);

    useEffect(() => {
        void (async () => {
            try {
                const [todosResult, usersResult] = await Promise.all([
                    api.get<{ data: Todo[] }>('/todos', { silent: true }),
                    api.get<{ data: TodoUser[] }>('/todos/assignable-users', { silent: true }),
                ]);
                setTodos(todosResult.data);
                setAssignableUsers(usersResult.data);
            } finally {
                setLoading(false);
            }
        })();
    }, []);

    const createTodo = useCallback(async (input: TodoInput) => {
        const { data } = await api.post<{ data: Todo }>('/todos', input, { silent: true });
        setTodos((current) => [data, ...current]);
        return data;
    }, []);

    const updateTodo = useCallback(async (id: string, input: TodoInput) => {
        const { data } = await api.patch<{ data: Todo }>(`/todos/${id}`, input, { silent: true });
        setTodos((current) => current.map((todo) => (todo.id === id ? data : todo)));
    }, []);

    const quickUpdateTodo = useCallback(async (id: string, input: TodoQuickInput) => {
        const { data } = await api.patch<{ data: Todo }>(`/todos/${id}/quick`, input, { silent: true });
        setTodos((current) => current.map((todo) => (todo.id === id ? data : todo)));
    }, []);

    const deleteTodo = useCallback(async (id: string) => {
        setTodos((current) => current.filter((todo) => todo.id !== id));
        await api.delete(`/todos/${id}`, { silent: true });
    }, []);

    return {
        todos,
        assignableUsers,
        loading,
        refetch: fetchTodos,
        createTodo,
        updateTodo,
        quickUpdateTodo,
        deleteTodo,
    };
}
