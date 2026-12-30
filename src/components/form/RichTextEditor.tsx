import { __ } from '@wordpress/i18n';
import { useEditor, EditorContent, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useEffect, useLayoutEffect, useState } from 'react';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import { createSentValues } from '../../utils/sentValues';

interface RichTextEditorProps {
    value: string;
    onChange: (content: string) => void;
    placeholder?: string;
    className?: string;
    ariaLabel: string;
    disabled?: boolean;
}

const MenuBar = ({ editor }: { editor: Editor | null }) => {
    const { prompt } = useNotifications();

    if (!editor) return null;

    // UPDATED: Proper button styling
    const buttonClass = (isActive: boolean) =>
        `px-2.5 py-1.5 mr-1 mb-1 rounded text-sm font-medium transition-colors border focus:outline-none ${
            isActive
                ? 'fl-bg-action fl-text-on-action fl-border-action'
                : 'fl-bg-surface fl-text-muted fl-border-control-border hover:fl-bg-sunken'
        }`;

    return (
        <div className="rich-text-editor-toolbar border-b fl-border-control-border p-2 flex flex-wrap gap-1 fl-bg-sunken rounded-t-md">
            <button
                onClick={() => editor.chain().focus().toggleBold().run()}
                className={buttonClass(editor.isActive('bold'))}
                type="button"
                title={__('Bold', 'free-library')}
            >
                <span className="font-bold">B</span>
            </button>
            <button
                onClick={() => editor.chain().focus().toggleItalic().run()}
                className={buttonClass(editor.isActive('italic'))}
                type="button"
                title={__('Italic', 'free-library')}
            >
                <span className="italic">I</span>
            </button>
            <button
                onClick={async () => {
                    const previousUrl = editor.getAttributes('link').href;
                    const url = await prompt({
                        title: __('Insert link', 'free-library'),
                        label: __('URL', 'free-library'),
                        defaultValue: previousUrl || '',
                        confirmLabel: __('Apply', 'free-library'),
                        cancelLabel: __('Cancel', 'free-library'),
                    });
                    if (url !== null && editor.isEditable && !editor.isDestroyed) {
                        if (url === '')
                            editor.chain().focus().extendMarkRange('link').unsetLink().run();
                        else
                            editor
                                .chain()
                                .focus()
                                .extendMarkRange('link')
                                .setLink({ href: url })
                                .run();
                    }
                }}
                className={buttonClass(editor.isActive('link'))}
                type="button"
                title={__('Link', 'free-library')}
            >
                <Icon name="admin-links" className="text-sm mt-0.5" />
            </button>
            <button
                onClick={() => editor.chain().focus().toggleBulletList().run()}
                className={buttonClass(editor.isActive('bulletList'))}
                type="button"
                title={__('Bullet List', 'free-library')}
            >
                <Icon name="editor-ul" className="text-sm mt-0.5" />
            </button>
            <button
                onClick={() => editor.chain().focus().toggleOrderedList().run()}
                className={buttonClass(editor.isActive('orderedList'))}
                type="button"
                title={__('Ordered List', 'free-library')}
            >
                <Icon name="editor-ol" className="text-sm mt-0.5" />
            </button>
            <button
                onClick={() => editor.chain().focus().unsetAllMarks().clearNodes().run()}
                className={buttonClass(false)}
                type="button"
                title={__('Clear Formatting', 'free-library')}
            >
                <Icon name="editor-removeformatting" className="text-sm mt-0.5" />
            </button>
        </div>
    );
};

const RichTextEditor = ({
    value,
    onChange,
    placeholder,
    className = '',
    ariaLabel,
    disabled = false,
}: RichTextEditorProps) => {
    const [sent] = useState(createSentValues);
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                link: {
                    openOnClick: false,
                    HTMLAttributes: {
                        class: 'fl-text-link underline',
                    },
                },
            }),
        ],
        content: value,
        editable: !disabled,
        onUpdate: ({ editor: updatedEditor }) => {
            const written = updatedEditor.getHTML();
            sent.add(written);
            onChange(written);
        },
        editorProps: {
            attributes: {
                class: 'prose prose-sm max-w-none focus:outline-none min-h-[150px] p-4',
                'aria-label': ariaLabel,
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-readonly': disabled ? 'true' : 'false',
            },
        },
    });

    useLayoutEffect(() => {
        if (editor && !editor.isDestroyed && editor.isEditable !== !disabled)
            editor.setEditable(!disabled, false);
    }, [editor, disabled]);

    useEffect(() => {
        if (!sent.isAnswer(value) && editor && value !== editor.getHTML()) {
            editor.commands.setContent(value, { emitUpdate: false });
        }
    }, [value, editor, sent]);

    return (
        <div
            className={`free-library-rich-text-editor border fl-border-control-border rounded fl-bg-surface ${className}`}
        >
            <fieldset disabled={disabled} className="m-0 min-w-0 border-0 p-0">
                <MenuBar editor={editor} />
            </fieldset>
            <EditorContent editor={editor} placeholder={placeholder} />
        </div>
    );
};

export default RichTextEditor;
