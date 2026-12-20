import { EditorContent, useEditor, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Heading2, Heading3, Italic, Link2, List, ListOrdered, Quote, Redo2, Strikethrough, Underline, Undo2 } from 'lucide-react';
import { useEffect, type ReactNode } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

interface RichTextEditorProps {
    id: string;
    value: string | null;
    onChange: (html: string) => void;
    placeholder?: string;
    invalid?: boolean;
}

/**
 * TipTap editor limited to the formatting App\Support\RichText keeps.
 */
export function RichTextEditor({ id, value, onChange, placeholder, invalid }: RichTextEditorProps) {
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                code: false,
                codeBlock: false,
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
            }),
        ],
        content: value ?? '',
        immediatelyRender: false,
        shouldRerenderOnTransaction: true,
        editorProps: { attributes: { id, 'aria-multiline': 'true', role: 'textbox', class: 'px-3.5 py-3' } },
        onUpdate: ({ editor }) => onChange(editor.isEmpty ? '' : editor.getHTML()),
    });

    // Keep in step when the value is replaced from outside (e.g. a reset).
    useEffect(() => {
        if (editor && value !== null && value !== editor.getHTML() && !editor.isFocused) {
            editor.commands.setContent(value, { emitUpdate: false });
        }
    }, [editor, value]);

    return (
        <div className={cn('overflow-hidden rounded-lg border border-input bg-background focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/25', invalid && 'border-destructive')}>
            {editor && <Toolbar editor={editor} />}
            <div className="rich-text relative">
                {editor?.isEmpty && placeholder && <p className="pointer-events-none absolute top-3 left-3.5 text-muted-foreground">{placeholder}</p>}
                <EditorContent editor={editor} />
            </div>
        </div>
    );
}

function Toolbar({ editor }: { editor: Editor }) {
    const { t } = useTrans();

    /**
     * Edit the entire link under the cursor. Cancel keeps the old address, while clearing
     * the address removes the link.
     */
    const setLink = () => {
        const previous = editor.getAttributes('link').href as string | undefined;
        const url = window.prompt(t('Link address'), previous ?? 'https://');

        if (url === null) {
            return;
        }

        if (url === '' || url === 'https://') {
            editor.chain().focus().extendMarkRange('link').unsetLink().run();
        } else {
            editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
        }
    };

    const chain = () => editor.chain().focus();

    return (
        <div className="flex flex-wrap gap-0.5 border-b bg-muted/40 p-1" role="toolbar" aria-label={t('Formatting')}>
            <ToolbarButton label={t('Bold')} active={editor.isActive('bold')} onClick={() => chain().toggleBold().run()}>
                <Bold />
            </ToolbarButton>
            <ToolbarButton label={t('Italic')} active={editor.isActive('italic')} onClick={() => chain().toggleItalic().run()}>
                <Italic />
            </ToolbarButton>
            <ToolbarButton label={t('Underline')} active={editor.isActive('underline')} onClick={() => chain().toggleUnderline().run()}>
                <Underline />
            </ToolbarButton>
            <ToolbarButton label={t('Strikethrough')} active={editor.isActive('strike')} onClick={() => chain().toggleStrike().run()}>
                <Strikethrough />
            </ToolbarButton>
            <span className="mx-1 w-px self-stretch bg-border" />
            <ToolbarButton label={t('Heading')} active={editor.isActive('heading', { level: 2 })} onClick={() => chain().toggleHeading({ level: 2 }).run()}>
                <Heading2 />
            </ToolbarButton>
            <ToolbarButton label={t('Subheading')} active={editor.isActive('heading', { level: 3 })} onClick={() => chain().toggleHeading({ level: 3 }).run()}>
                <Heading3 />
            </ToolbarButton>
            <ToolbarButton label={t('Bulleted list')} active={editor.isActive('bulletList')} onClick={() => chain().toggleBulletList().run()}>
                <List />
            </ToolbarButton>
            <ToolbarButton label={t('Numbered list')} active={editor.isActive('orderedList')} onClick={() => chain().toggleOrderedList().run()}>
                <ListOrdered />
            </ToolbarButton>
            <ToolbarButton label={t('Quote')} active={editor.isActive('blockquote')} onClick={() => chain().toggleBlockquote().run()}>
                <Quote />
            </ToolbarButton>
            <ToolbarButton label={t('Link')} active={editor.isActive('link')} onClick={setLink}>
                <Link2 />
            </ToolbarButton>
            <span className="ml-auto" />
            <ToolbarButton label={t('Undo')} disabled={!editor.can().undo()} onClick={() => chain().undo().run()}>
                <Undo2 />
            </ToolbarButton>
            <ToolbarButton label={t('Redo')} disabled={!editor.can().redo()} onClick={() => chain().redo().run()}>
                <Redo2 />
            </ToolbarButton>
        </div>
    );
}

function ToolbarButton({ label, active, disabled, onClick, children }: { label: string; active?: boolean; disabled?: boolean; onClick: () => void; children: ReactNode }) {
    return (
        <button
            type="button"
            title={label}
            aria-label={label}
            aria-pressed={active}
            disabled={disabled}
            onClick={onClick}
            className={cn('grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-background hover:text-foreground disabled:opacity-40 [&_svg]:size-4', active && 'bg-background text-foreground shadow-xs')}
        >
            {children}
        </button>
    );
}
