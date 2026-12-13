import { Pencil, Pin, PinOff, Trash2 } from 'lucide-react';
import clsx from 'clsx';
import type { Note, NoteColor } from '@/components/notes/types';
import { useNotes } from '@/components/notes/notes-provider';
import { previewText } from '@/components/notes/preview-text';

export const NOTE_CARD_COLOR: Record<NoteColor, string> = {
    yellow: 'bg-amber-100 border-amber-200 dark:bg-amber-900/40 dark:border-amber-800',
    pink: 'bg-pink-100 border-pink-200 dark:bg-pink-900/40 dark:border-pink-800',
    blue: 'bg-sky-100 border-sky-200 dark:bg-sky-900/40 dark:border-sky-800',
    green: 'bg-emerald-100 border-emerald-200 dark:bg-emerald-900/40 dark:border-emerald-800',
    purple: 'bg-violet-100 border-violet-200 dark:bg-violet-900/40 dark:border-violet-800',
};

/**
 * The sticky-note visual itself — used both as a static grid tile (/notes)
 * and, wrapped with dnd-kit drag handling, as a floating overlay card.
 *
 * Clicking the body opens a read-only view (`onView`) — editing is the
 * separate, deliberate pencil action, not the click target itself.
 */
export function NoteCard({
    note,
    onView,
    onEdit,
    dragHandleProps,
    className,
}: {
    note: Note;
    onView: () => void;
    onEdit: () => void;
    /** Spread onto the drag handle when rendered inside the floating overlay. */
    dragHandleProps?: Record<string, unknown>;
    className?: string;
}) {
    const { updateNote, deleteNote } = useNotes();

    return (
        <div
            className={clsx(
                'group relative flex h-56 w-56 flex-col overflow-hidden rounded-lg border shadow-sm',
                NOTE_CARD_COLOR[note.color],
                className,
            )}
        >
            <div
                {...dragHandleProps}
                className={clsx('flex items-center justify-between gap-1 px-2.5 pt-2', dragHandleProps && 'cursor-grab active:cursor-grabbing')}
            >
                <span className="truncate text-sm font-semibold text-gray-800 dark:text-gray-100">
                    {note.title || 'Untitled note'}
                </span>

                <div className="flex shrink-0 items-center gap-0.5 opacity-0 transition-opacity group-hover:opacity-100">
                    <button
                        type="button"
                        title="Edit note"
                        onClick={onEdit}
                        className="flex size-6 items-center justify-center rounded-md text-gray-600 hover:bg-black/10 dark:text-gray-300 dark:hover:bg-white/10"
                    >
                        <Pencil className="size-3.5" />
                    </button>
                    <button
                        type="button"
                        title={note.is_pinned ? 'Unpin from screen' : 'Pin to screen'}
                        onClick={() => void updateNote(note.id, { is_pinned: !note.is_pinned })}
                        className="flex size-6 items-center justify-center rounded-md text-gray-600 hover:bg-black/10 dark:text-gray-300 dark:hover:bg-white/10"
                    >
                        {note.is_pinned ? <PinOff className="size-3.5" /> : <Pin className="size-3.5" />}
                    </button>
                    <button
                        type="button"
                        title="Delete note"
                        onClick={() => void deleteNote(note.id)}
                        className="flex size-6 items-center justify-center rounded-md text-gray-600 hover:bg-black/10 dark:text-gray-300 dark:hover:bg-white/10"
                    >
                        <Trash2 className="size-3.5" />
                    </button>
                </div>
            </div>

            <button
                type="button"
                onClick={onView}
                className="min-w-0 flex-1 overflow-hidden px-2.5 py-2 text-left text-sm text-gray-700 dark:text-gray-200"
            >
                {note.body ? previewText(note.body) : <span className="opacity-60">Empty note — click to view.</span>}
            </button>
        </div>
    );
}
