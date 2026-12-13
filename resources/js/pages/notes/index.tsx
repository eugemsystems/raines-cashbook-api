import { Head } from '@inertiajs/react';
import { Plus, StickyNote } from 'lucide-react';
import { Suspense, useState } from 'react';
import { NoteCard } from '@/components/notes/note-card';
import { LazyNoteEditDialog } from '@/components/notes/lazy-note-edit-dialog';
import { NoteViewDialog } from '@/components/notes/note-view-dialog';
import { useNotes } from '@/components/notes/notes-provider';
import type { Note } from '@/components/notes/types';
import { Button, Spinner } from '@tailux/components/ui';

export default function NotesIndex() {
    const { notes, loading } = useNotes();
    const [viewing, setViewing] = useState<Note | null>(null);
    const [viewOpen, setViewOpen] = useState(false);
    const [editing, setEditing] = useState<Note | null>(null);
    const [editOpen, setEditOpen] = useState(false);

    function openNew() {
        setEditing(null);
        setEditOpen(true);
    }

    function openView(note: Note) {
        setViewing(note);
        setViewOpen(true);
    }

    function openEdit(note: Note | null) {
        setViewOpen(false);
        setEditing(note);
        setEditOpen(true);
    }

    return (
        <>
            <Head title="Notes" />

            <div className="flex items-center justify-between gap-4">
                <div>
                    <h1 className="dark:text-dark-100 text-xl font-semibold text-gray-800">Notes</h1>
                    <p className="dark:text-dark-300 text-sm text-gray-500">
                        Personal sticky notes. Pin one to keep it floating on screen wherever you go.
                    </p>
                </div>

                <Button color="primary" className="gap-1.5" onClick={openNew}>
                    <Plus className="size-4" />
                    New note
                </Button>
            </div>

            {loading ? (
                <div className="flex justify-center py-16">
                    <Spinner />
                </div>
            ) : notes.length === 0 ? (
                <div className="dark:border-dark-500 mt-8 flex flex-col items-center gap-3 rounded-lg border border-dashed border-gray-300 py-16 text-center">
                    <StickyNote className="dark:text-dark-400 size-8 text-gray-400" />
                    <p className="dark:text-dark-300 text-sm text-gray-500">No notes yet — create your first one.</p>
                    <Button color="primary" className="gap-1.5" onClick={openNew}>
                        <Plus className="size-4" />
                        New note
                    </Button>
                </div>
            ) : (
                <div className="mt-6 flex flex-wrap gap-4">
                    {notes.map((note) => (
                        <NoteCard key={note.id} note={note} onView={() => openView(note)} onEdit={() => openEdit(note)} />
                    ))}
                </div>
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
