import { lazy } from 'react';

/**
 * The edit dialog pulls in Tiptap, which is otherwise unused on every page
 * that never opens a note — load it only once a note is actually opened,
 * instead of bundling it into the app-wide chunk that every page pays for.
 */
export const LazyNoteEditDialog = lazy(() =>
    import('@/components/notes/note-edit-dialog').then((module) => ({ default: module.NoteEditDialog })),
);
