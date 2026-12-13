export type TodoCategory = 'personal' | 'work' | 'important' | 'someday';
export type TodoPriority = 'low' | 'medium' | 'high';
export type TodoStatus = 'pending' | 'in_progress' | 'completed';

export const TODO_CATEGORIES: { value: TodoCategory; label: string }[] = [
    { value: 'personal', label: 'Personal' },
    { value: 'work', label: 'Work' },
    { value: 'important', label: 'Important' },
    { value: 'someday', label: 'Someday' },
];

export const TODO_PRIORITIES: { value: TodoPriority; label: string }[] = [
    { value: 'low', label: 'Low' },
    { value: 'medium', label: 'Medium' },
    { value: 'high', label: 'High' },
];

export type TodoUser = {
    id: number;
    name: string;
    avatar_url: string | null;
};

export type Todo = {
    id: string;
    title: string;
    description: string | null;
    category: TodoCategory;
    priority: TodoPriority;
    status: TodoStatus;
    is_favorite: boolean;
    due_date: string | null;
    completed_at: string | null;
    created_at: string;
    updated_at: string;
    creator: TodoUser;
    assignee: TodoUser | null;
    is_creator: boolean;
    is_assignee: boolean;
};

export type TodoInput = {
    title?: string;
    description?: string | null;
    category?: TodoCategory;
    priority?: TodoPriority;
    due_date?: string | null;
    assigned_to?: number | null;
};

export type TodoQuickInput = {
    status?: TodoStatus;
    is_favorite?: boolean;
};
