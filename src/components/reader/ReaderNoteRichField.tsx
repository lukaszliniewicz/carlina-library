/** The field of a note, where bold words are bold and lists are lists. It reads and writes the note's plain text. */
import {
    forwardRef,
    useEffect,
    useImperativeHandle,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import { flushSync } from 'react-dom';
import { Editor } from '@tiptap/react';
import { spokenPiece } from '../../speech/insertSpoken';
import { createSentValues } from '../../utils/sentValues';
import {
    documentToReaderNote,
    leaveReaderNoteList,
    READER_NOTE_PARTS,
    readerNoteToDocument,
} from './readerNoteDocument';
import type {
    ReaderNoteFieldHandle,
    ReaderNoteFieldProps,
    ReaderNoteFormat,
} from './readerNoteField';
import { readerNoteLinesToPlainText, readReaderNote, writeReaderNote } from './readerNoteText';

const toDocument = (value: string) => readerNoteToDocument(readReaderNote(value));

const formatsAt = (editor: Editor): ReaderNoteFormat[] => [
    ...(editor.isActive('bold') ? ['bold' as const] : []),
    ...(editor.isActive('italic') ? ['italic' as const] : []),
    ...(editor.isActive('bulletList') ? ['bullet-list' as const] : []),
    ...(editor.isActive('orderedList') ? ['numbered-list' as const] : []),
];

const isBlank = ({ doc }: Editor['state']): boolean =>
    doc.childCount === 1 && doc.firstChild?.type.name === 'paragraph' && !doc.textContent;

/** The end of what is marked, in a line of text. With everything marked, that is the end of the last one. */
const endOfSelection = ({ doc, selection }: Editor['state']): number => {
    if (selection.$to.parent.isTextblock) return selection.to;
    let end = 1;
    doc.descendants((node, at) => {
        if (node.isTextblock) end = at + 1 + node.content.size;
    });
    return end;
};

const ReaderNoteRichField = forwardRef<ReaderNoteFieldHandle, ReaderNoteFieldProps>(
    function RichField(props, ref) {
        const { value, focusOnMount, placeholder, ariaLabel, className } = props;
        const propsRef = useRef(props);
        propsRef.current = props;
        const boxRef = useRef<HTMLDivElement>(null);
        const editorRef = useRef<Editor | null>(null);
        /** The text that the field and the form agree on. */
        const agreedRef = useRef(value);
        const [sent] = useState(createSentValues);
        const [blank, setBlank] = useState(!value.trim());

        useLayoutEffect(() => {
            if (!boxRef.current) return undefined;
            const editor = new Editor({
                element: { mount: boxRef.current },
                extensions: READER_NOTE_PARTS,
                content: toDocument(agreedRef.current),
                // The Library is drawn in a tree of its own, where a style in the head does nothing.
                injectCSS: false,
                enableInputRules: ['typedSigns', 'bulletList', 'orderedList'],
                // Pasted text is read by the same rules as a saved note, below.
                enablePasteRules: false,
                editorProps: {
                    handleKeyDown: (_view, event) => {
                        // Escape and Enter belong to whoever chooses a word for Japanese or Hindi.
                        if (event.isComposing) return false;
                        if (event.key === 'Escape') {
                            propsRef.current.onEscape();
                            return true;
                        }
                        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                            propsRef.current.onSubmit();
                            return true;
                        }
                        return false;
                    },
                    // What was copied from a note keeps its looks. Everything else comes as text, and signs in it count.
                    handlePaste: (view, event) => {
                        const copied = event.clipboardData;
                        const text = copied?.getData('text/plain');
                        if (!text || copied?.getData('text/html').includes('data-pm-slice'))
                            return false;
                        return view.pasteText(text);
                    },
                    clipboardTextParser: (text, _context, _plain, view) => {
                        const pasted = view.state.schema.nodeFromJSON(toDocument(text));
                        return pasted.slice(0, pasted.content.size);
                    },
                    clipboardTextSerializer: ({ content }) => {
                        const lines = documentToReaderNote(content);
                        const [only] = lines;
                        return readerNoteLinesToPlainText(
                            only && lines.length === 1 ? [{ ...only, kind: 'text' }] : lines,
                        );
                    },
                },
                onUpdate: ({ editor: { state } }) => {
                    setBlank(isBlank(state));
                    const written = writeReaderNote(documentToReaderNote(state.doc.content));
                    if (written === agreedRef.current) return;
                    agreedRef.current = written;
                    sent.add(written);
                    // At once, as a plain field does: Ctrl+Enter may follow, and saves what the form has.
                    flushSync(() => propsRef.current.onChange(written));
                },
                onTransaction: ({ editor: changed }) => {
                    propsRef.current.onFormats?.(formatsAt(changed));
                },
            });
            editorRef.current = editor;
            propsRef.current.onFormats?.(formatsAt(editor));
            return () => {
                editorRef.current = null;
                editor.destroy();
            };
        }, [sent]);

        // Whoever opens a note that is there goes on where it ends.
        useEffect(() => {
            if (focusOnMount) editorRef.current?.commands.focus('end');
        }, [focusOnMount]);

        useEffect(() => {
            const editor = editorRef.current;
            if (sent.isAnswer(value) || !editor || value === agreedRef.current) return;
            agreedRef.current = value;
            editor.commands.setContent(toDocument(value), { emitUpdate: false });
            setBlank(isBlank(editor.state));
        }, [value, sent]);

        useImperativeHandle(ref, () => ({
            focus: () => {
                editorRef.current?.commands.focus();
            },
            toggle: (format) => {
                const editor = editorRef.current;
                if (!editor) return;
                // Only the line with the cursor leaves its list, and the lines after it keep their numbers.
                if (
                    format.endsWith('list') &&
                    formatsAt(editor).includes(format) &&
                    leaveReaderNoteList(editor)
                ) {
                    editor.commands.focus();
                    return;
                }
                const chain = editor.chain().focus();
                if (format === 'bold') chain.toggleBold().run();
                else if (format === 'italic') chain.toggleItalic().run();
                else if (format === 'bullet-list') chain.toggleBulletList().run();
                else chain.toggleOrderedList().run();
            },
            speak: (spoken) => {
                const editor = editorRef.current;
                if (!editor) return;
                const at = endOfSelection(editor.state);
                const { parent, parentOffset } = editor.state.doc.resolve(at);
                const piece = spokenPiece(
                    parent.textBetween(0, parentOffset),
                    parent.textBetween(parentOffset, parent.content.size),
                    spoken.replace(/\s*\n\s*/g, ' '),
                );
                if (!piece.text) return;
                editor
                    .chain()
                    .command(({ tr }) => {
                        tr.insertText(piece.text, at);
                        return true;
                    })
                    .setTextSelection(at + piece.cursor)
                    .scrollIntoView()
                    .run();
            },
        }));

        return (
            <div className="relative flex min-h-0 flex-1 flex-col">
                {blank && (
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute inset-x-3 top-2 truncate text-sm leading-6 fl-text-muted pointer-coarse:text-base pointer-coarse:leading-6"
                    >
                        {placeholder}
                    </span>
                )}
                <div
                    ref={boxRef}
                    role="textbox"
                    tabIndex={0}
                    aria-multiline="true"
                    aria-label={ariaLabel}
                    aria-placeholder={placeholder}
                    aria-keyshortcuts="Control+Enter Meta+Enter"
                    className={className}
                />
            </div>
        );
    },
);

export default ReaderNoteRichField;
