import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import clsx from 'clsx';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { NoteEditor } from '@/components/notes/note-editor';
import { NOTE_COLORS } from '@/components/notes/types';
import type { Note, NoteColor, NoteInput } from '@/components/notes/types';
import { useNotes } from '@/components/notes/notes-provider';
import { Button, Input, Spinner } from '@tailux/components/ui';

const COLOR_SWATCH: Record<NoteColor, string> = {
    yellow: 'bg-amber-300',
    pink: 'bg-pink-300',
    blue: 'bg-sky-300',
    green: 'bg-emerald-300',
    purple: 'bg-violet-300',
};

export function NoteEditDialog({
    note,
    open,
    onOpenChange,
}: {
    note: Note | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { createNote, updateNote, deleteNote } = useNotes();
    const [title, setTitle] = useState(note?.title ?? '');
    const [body, setBody] = useState(note?.body ?? '');
    const [color, setColor] = useState<NoteColor>(note?.color ?? 'yellow');
    const [saving, setSaving] = useState(false);

    // Re-seed local state whenever a different note (or a fresh "new note")
    // opens in this same dialog instance.
    const [openedFor, setOpenedFor] = useState(note?.id ?? null);
    if (open && openedFor !== (note?.id ?? null)) {
        setOpenedFor(note?.id ?? null);
        setTitle(note?.title ?? '');
        setBody(note?.body ?? '');
        setColor(note?.color ?? 'yellow');
    }

    async function handleSave() {
        setSaving(true);

        try {
            const input: NoteInput = { title: title || null, body: body || null, color };

            if (note) {
                await updateNote(note.id, input);
            } else {
                await createNote(input);
            }

            onOpenChange(false);
        } finally {
            setSaving(false);
        }
    }

    async function handleDelete() {
        if (!note) {
            return;
        }

        setSaving(true);

        try {
            await deleteNote(note.id);
            onOpenChange(false);
        } finally {
            setSaving(false);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{note ? 'Edit note' : 'New note'}</DialogTitle>
                </DialogHeader>

                <div className="space-y-3">
                    <Input
                        label="Title (optional)"
                        placeholder="Untitled note"
                        value={title}
                        onChange={(e) => setTitle(e.target.value)}
                    />

                    <NoteEditor content={body} onChange={setBody} autofocus={!note} />

                    <div className="flex items-center gap-2">
                        <span className="dark:text-dark-300 text-xs text-gray-500">Color</span>
                        {NOTE_COLORS.map((swatch) => (
                            <button
                                key={swatch}
                                type="button"
                                aria-label={swatch}
                                onClick={() => setColor(swatch)}
                                className={clsx(
                                    'size-6 rounded-full ring-offset-2 ring-offset-white transition-all dark:ring-offset-dark-700',
                                    COLOR_SWATCH[swatch],
                                    color === swatch && 'ring-2 ring-gray-800 dark:ring-dark-100',
                                )}
                            />
                        ))}
                    </div>
                </div>

                <DialogFooter className="items-center sm:justify-between">
                    {note ? (
                        <Button
                            type="button"
                            variant="outlined"
                            color="error"
                            className="gap-1.5"
                            disabled={saving}
                            onClick={handleDelete}
                        >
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
