import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Italic, List, ListOrdered, Strikethrough } from 'lucide-react';
import clsx from 'clsx';

type NoteEditorProps = {
    content: string;
    onChange: (html: string) => void;
    autofocus?: boolean;
};

/**
 * The formatting toolbar + editable body shared by the create and edit
 * dialogs — bold/italic/strikethrough/lists, the same handful of options a
 * desktop sticky-notes app offers.
 */
export function NoteEditor({ content, onChange, autofocus }: NoteEditorProps) {
    const editor = useEditor({
        extensions: [StarterKit],
        content,
        autofocus: autofocus ? 'end' : false,
        editorProps: {
            attributes: {
                class: 'note-content min-h-[120px] text-sm focus:outline-none',
            },
        },
        onUpdate: ({ editor }) => onChange(editor.getHTML()),
    });

    if (!editor) {
        return null;
    }

    return (
        <div className="dark:border-dark-500 rounded-lg border border-gray-200">
            <div className="dark:border-dark-500 flex items-center gap-1 border-b border-gray-200 p-1.5">
                <ToolbarButton
                    active={editor.isActive('bold')}
                    onClick={() => editor.chain().focus().toggleBold().run()}
                    label="Bold"
                >
                    <Bold className="size-3.5" />
                </ToolbarButton>
                <ToolbarButton
                    active={editor.isActive('italic')}
                    onClick={() => editor.chain().focus().toggleItalic().run()}
                    label="Italic"
                >
                    <Italic className="size-3.5" />
                </ToolbarButton>
                <ToolbarButton
                    active={editor.isActive('strike')}
                    onClick={() => editor.chain().focus().toggleStrike().run()}
                    label="Strikethrough"
                >
                    <Strikethrough className="size-3.5" />
                </ToolbarButton>
                <ToolbarButton
                    active={editor.isActive('bulletList')}
                    onClick={() => editor.chain().focus().toggleBulletList().run()}
                    label="Bullet list"
                >
                    <List className="size-3.5" />
                </ToolbarButton>
                <ToolbarButton
                    active={editor.isActive('orderedList')}
                    onClick={() => editor.chain().focus().toggleOrderedList().run()}
                    label="Numbered list"
                >
                    <ListOrdered className="size-3.5" />
                </ToolbarButton>
            </div>

            <EditorContent editor={editor} className="p-3" />
        </div>
    );
}

function ToolbarButton({
    active,
    onClick,
    label,
    children,
}: {
    active: boolean;
    onClick: () => void;
    label: string;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            aria-pressed={active}
            onClick={onClick}
            className={clsx(
                'flex size-7 items-center justify-center rounded-md transition-colors',
                active
                    ? 'bg-primary-600 text-white'
                    : 'dark:text-dark-200 dark:hover:bg-dark-600 text-gray-600 hover:bg-gray-100',
            )}
        >
            {children}
        </button>
    );
}
