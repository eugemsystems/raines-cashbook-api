import { usePage } from '@inertiajs/react';
import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import type { PropsWithChildren } from 'react';
import { api } from '@/lib/api';
import type { Note, NoteInput } from '@/components/notes/types';

const WIDGET_VISIBLE_KEY = 'notes_widget_visible';

type NotesContextValue = {
    notes: Note[];
    loading: boolean;
    createNote: (input?: NoteInput) => Promise<Note>;
    updateNote: (id: string, input: NoteInput) => Promise<void>;
    updatePosition: (id: string, position_x: number, position_y: number, z_index: number) => Promise<void>;
    deleteNote: (id: string) => Promise<void>;
    widgetVisible: boolean;
    toggleWidget: () => void;
    bringToFront: (id: string) => number;
};

const NotesContext = createContext<NotesContextValue | null>(null);

/**
 * Fetches the signed-in user's notes once and shares them (plus the CRUD
 * operations) between the /notes page and the floating overlay so the two
 * never drift out of sync or double-fetch.
 */
export function NotesProvider({ children }: PropsWithChildren) {
    const { modules } = usePage().props;
    const notesEnabled = (modules ?? []).includes('notes');

    const [notes, setNotes] = useState<Note[]>([]);
    const [loading, setLoading] = useState(notesEnabled);
    const [widgetVisible, setWidgetVisible] = useState(() => {
        if (typeof window === 'undefined') {
            return true;
        }

        return localStorage.getItem(WIDGET_VISIBLE_KEY) !== '0';
    });

    useEffect(() => {
        if (!notesEnabled) {
            setLoading(false);
            return;
        }

        let cancelled = false;

        void (async () => {
            try {
                const { data } = await api.get<{ data: Note[] }>('/notes', { silent: true });
                if (!cancelled) {
                    setNotes(data);
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [notesEnabled]);

    const createNote = useCallback(async (input: NoteInput = {}) => {
        const { data } = await api.post<{ data: Note }>('/notes', input, { silent: true });
        setNotes((current) => [data, ...current]);
        return data;
    }, []);

    const updateNote = useCallback(async (id: string, input: NoteInput) => {
        const { data } = await api.patch<{ data: Note }>(`/notes/${id}`, input, { silent: true });
        setNotes((current) => current.map((note) => (note.id === id ? data : note)));
    }, []);

    const updatePosition = useCallback(async (id: string, position_x: number, position_y: number, z_index: number) => {
        setNotes((current) =>
            current.map((note) => (note.id === id ? { ...note, position_x, position_y, z_index } : note)),
        );

        await api.patch(`/notes/${id}/position`, { position_x, position_y, z_index }, { silent: true });
    }, []);

    const deleteNote = useCallback(async (id: string) => {
        setNotes((current) => current.filter((note) => note.id !== id));
        await api.delete(`/notes/${id}`, { silent: true });
    }, []);

    const toggleWidget = useCallback(() => {
        setWidgetVisible((current) => {
            const next = !current;
            localStorage.setItem(WIDGET_VISIBLE_KEY, next ? '1' : '0');
            return next;
        });
    }, []);

    const bringToFront = useCallback(
        (id: string) => {
            const nextZ = Math.max(0, ...notes.map((note) => note.z_index)) + 1;
            setNotes((current) => current.map((note) => (note.id === id ? { ...note, z_index: nextZ } : note)));
            return nextZ;
        },
        [notes],
    );

    const value = useMemo<NotesContextValue>(
        () => ({ notes, loading, createNote, updateNote, updatePosition, deleteNote, widgetVisible, toggleWidget, bringToFront }),
        [notes, loading, createNote, updateNote, updatePosition, deleteNote, widgetVisible, toggleWidget, bringToFront],
    );

    return <NotesContext.Provider value={value}>{children}</NotesContext.Provider>;
}

export function useNotes(): NotesContextValue {
    const context = useContext(NotesContext);

    if (!context) {
        throw new Error('useNotes must be used within a NotesProvider');
    }

    return context;
}
