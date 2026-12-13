export type NoteColor = 'yellow' | 'pink' | 'blue' | 'green' | 'purple';

export const NOTE_COLORS: NoteColor[] = ['yellow', 'pink', 'blue', 'green', 'purple'];

export type Note = {
    id: string;
    title: string | null;
    body: string | null;
    color: NoteColor;
    position_x: number;
    position_y: number;
    z_index: number;
    is_pinned: boolean;
    created_at: string;
    updated_at: string;
};

export type NoteInput = {
    title?: string | null;
    body?: string | null;
    color?: NoteColor;
    is_pinned?: boolean;
};
