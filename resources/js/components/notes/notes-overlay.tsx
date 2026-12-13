import { DndContext, useDraggable } from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import { CSS } from '@dnd-kit/utilities';
import { StickyNote } from 'lucide-react';
import { Suspense, useState } from 'react';
import { usePage } from '@inertiajs/react';
import clsx from 'clsx';
import { NoteCard } from '@/components/notes/note-card';
import { LazyNoteEditDialog } from '@/components/notes/lazy-note-edit-dialog';
import { NoteViewDialog } from '@/components/notes/note-view-dialog';
import { useNotes } from '@/components/notes/notes-provider';
import type { Note } from '@/components/notes/types';

/**
 * The floating, draggable layer of pinned notes — mounted once in the app
 * layout so it stays put across Inertia page visits. Off by default for a
 * signed-out visitor or when the `notes` module itself is disabled.
 */
export function NotesOverlay() {
    const { modules } = usePage().props;
    const { notes, widgetVisible, toggleWidget, updatePosition, bringToFront } = useNotes();
    const [viewing, setViewing] = useState<Note | null>(null);
    const [viewOpen, setViewOpen] = useState(false);
    const [editing, setEditing] = useState<Note | null>(null);
    const [editOpen, setEditOpen] = useState(false);

    if (!(modules ?? []).includes('notes')) {
        return null;
    }

    const pinned = notes.filter((note) => note.is_pinned);

    function handleDragEnd(event: DragEndEvent) {
        const note = pinned.find((candidate) => candidate.id === event.active.id);
        if (!note) {
            return;
        }

        const nextX = Math.max(0, note.position_x + event.delta.x);
        const nextY = Math.max(0, note.position_y + event.delta.y);
        void updatePosition(note.id, nextX, nextY, note.z_index);
    }

    function openEdit(note: Note | null) {
        setViewOpen(false);
        setEditing(note);
        setEditOpen(true);
    }

    return (
        <>
            <button
                type="button"
                title={widgetVisible ? 'Hide sticky notes' : 'Show sticky notes'}
                onClick={toggleWidget}
                className={clsx(
                    'fixed right-5 bottom-5 z-40 flex size-11 items-center justify-center rounded-full shadow-lg transition-colors',
                    widgetVisible
                        ? 'bg-primary-600 text-white hover:bg-primary-700'
                        : 'dark:bg-dark-600 dark:text-dark-100 bg-white text-gray-600 hover:bg-gray-100',
                )}
            >
                <StickyNote className="size-5" />
            </button>

            {widgetVisible && (
                <DndContext onDragEnd={handleDragEnd}>
                    {pinned.map((note) => (
                        <FloatingNote
                            key={note.id}
                            note={note}
                            onView={() => {
                                setViewing(note);
                                setViewOpen(true);
                                bringToFront(note.id);
                            }}
                            onEdit={() => {
                                openEdit(note);
                                bringToFront(note.id);
                            }}
                        />
                    ))}
                </DndContext>
            )}

            <NoteViewDialog note={viewing} open={viewOpen} onOpenChange={setViewOpen} onEdit={() => openEdit(viewing)} />

            {editOpen && (
                <Suspense fallback={null}>
                    <LazyNoteEditDialog note={editing} open={editOpen} onOpenChange={setEditOpen} />
                </Suspense>
            )}
        </>
    );
}

function FloatingNote({ note, onView, onEdit }: { note: Note; onView: () => void; onEdit: () => void }) {
    const { attributes, listeners, setNodeRef, transform } = useDraggable({ id: note.id });

    return (
        <div
            ref={setNodeRef}
            style={{
                position: 'fixed',
                left: note.position_x,
                top: note.position_y,
                zIndex: 30 + note.z_index,
                transform: CSS.Translate.toString(transform),
            }}
        >
            <NoteCard note={note} onView={onView} onEdit={onEdit} dragHandleProps={{ ...attributes, ...listeners }} />
        </div>
    );
}
