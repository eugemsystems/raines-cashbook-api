import { Pencil } from 'lucide-react';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { NOTE_CARD_COLOR } from '@/components/notes/note-card';
import type { Note } from '@/components/notes/types';
import { Button } from '@tailux/components/ui';

/**
 * A read-only, full-content view of a note — what opens when you click its
 * card. Editing is a deliberate second step (the pencil below, or the icon
 * on the card itself), not the click target itself.
 */
export function NoteViewDialog({
    note,
    open,
    onOpenChange,
    onEdit,
}: {
    note: Note | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onEdit: () => void;
}) {
    if (!note) {
        return null;
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={`sm:max-w-md ${NOTE_CARD_COLOR[note.color]}`}>
                <DialogHeader>
                    <DialogTitle className="text-gray-800 dark:text-gray-100">
                        {note.title || 'Untitled note'}
                    </DialogTitle>
                </DialogHeader>

                <div
                    className="note-content max-h-[50vh] overflow-y-auto text-sm text-gray-700 dark:text-gray-200"
                    dangerouslySetInnerHTML={{ __html: note.body || '<p class="opacity-60">Empty note.</p>' }}
                />

                <DialogFooter>
                    <Button type="button" color="primary" className="gap-1.5" onClick={onEdit}>
                        <Pencil className="size-4" />
                        Edit
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
