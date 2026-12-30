/** What the field of a note is made of, and the way between it and the lines of a note. */
import { Extension, markInputRule, Node, type Editor, type JSONContent } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { isSameReaderNoteList, readerNoteIndent, type ReaderNoteLine } from './readerNoteText';

type NoteNode = Editor['state']['doc'];

const isList = (node: NoteNode | null | undefined): boolean =>
    node?.type.name === 'bulletList' || node?.type.name === 'orderedList';

/** The list that the cursor is in, with the place of its line. Null outside a list, and with more than a line marked. */
const listHere = ({ state: { selection } }: Editor) => {
    const { $from, $to } = selection;
    const list = $from.depth === 3 ? $from.node(1) : null;
    return list && isList(list) && $from.sameParent($to)
        ? { list, at: $from.before(1), index: $from.index(1), paragraph: $from.parent, $from, $to }
        : null;
};

/** Makes the line with the cursor an ordinary one. The lines of the list after it keep their numbers. */
export const leaveReaderNoteList = (editor: Editor): boolean => {
    const here = listHere(editor);
    if (!here) return false;
    const { list, at, index, paragraph, $from, $to } = here;
    const before = list.children.slice(0, index);
    const after = list.children.slice(index + 1);
    const first = before.length ? list.type.create(list.attrs, before) : null;
    const start = Number(list.attrs.start ?? 1) + index + 1;
    const last = after.length ? list.type.create({ ...list.attrs, start }, after) : null;
    const text = at + (first?.nodeSize ?? 0) + 1;
    return editor
        .chain()
        .command(({ tr }) => {
            tr.replaceWith(at, at + list.nodeSize, [
                ...(first ? [first] : []),
                paragraph,
                ...(last ? [last] : []),
            ]);
            return true;
        })
        .setTextSelection({ from: text + $from.parentOffset, to: text + $to.parentOffset })
        .scrollIntoView()
        .run();
};

/** Puts the next line behind the one that ends here. Whatever that line was in goes when it is empty. */
const joinNextLine = (editor: Editor, end: number): boolean => {
    const { doc } = editor.state;
    let next: { node: NoteNode; at: number } | undefined;
    doc.nodesBetween(end + 1, doc.content.size, (node, at) => {
        if (!next && node.isTextblock && at >= end) next = { node, at };
        return !next;
    });
    if (!next) return false;
    const { node } = next;
    const $next = doc.resolve(next.at);
    let depth = $next.depth;
    while (depth > 0 && $next.node(depth).childCount === 1) depth -= 1;
    const from = depth === $next.depth ? next.at : $next.before(depth + 1);
    const to = depth === $next.depth ? next.at + node.nodeSize : $next.after(depth + 1);
    // When a numbered list loses its first line, the others keep their numbers.
    const start = depth === 1 && $next.index(1) === 0 ? $next.node(1).attrs.start : undefined;
    return editor
        .chain()
        .command(({ tr }) => {
            tr.delete(from, to);
            if (start !== undefined) tr.setNodeAttribute(from - 1, 'start', Number(start) + 1);
            tr.insert(end, node.content);
            return true;
        })
        .setTextSelection(end)
        .scrollIntoView()
        .run();
};

/** One line of a list. Notes have no lists in lists, so Tab goes on to the next control. */
const ListLine = Node.create({
    name: 'listItem',
    content: 'paragraph',
    defining: true,
    addAttributes: () => ({
        indent: {
            default: '',
            parseHTML: () => '',
            renderHTML: ({ indent }: { indent?: string }) => {
                const width = readerNoteIndent(indent);
                return width ? { style: `margin-inline-start: ${width}ch` } : {};
            },
        },
    }),
    parseHTML: () => [{ tag: 'li' }],
    renderHTML: ({ HTMLAttributes }) => ['li', HTMLAttributes, 0],
    addKeyboardShortcuts() {
        const newLine = () => {
            const here = listHere(this.editor);
            if (here && !here.paragraph.content.size) return leaveReaderNoteList(this.editor);
            return this.editor.commands.splitListItem(this.name);
        };
        // The usual keys for joining lines know two paragraphs. Around a list they would mark a whole
        // line of it, and take it away with the next press.
        const backwards = () => {
            const { state } = this.editor;
            const { $from, empty } = state.selection;
            if (!empty || $from.parentOffset > 0) return false;
            if (leaveReaderNoteList(this.editor)) return true;
            // The end of the last line in a list is three steps before the end of the list.
            return $from.depth === 1 && isList(state.doc.resolve($from.before()).nodeBefore)
                ? joinNextLine(this.editor, $from.before() - 3)
                : false;
        };
        const forwards = () => {
            const { $from, empty } = this.editor.state.selection;
            const { parent, parentOffset } = $from;
            return empty && parent.isTextblock && parentOffset === parent.content.size
                ? joinNextLine(this.editor, $from.pos)
                : false;
        };
        return {
            Enter: newLine,
            'Shift-Enter': () => newLine() || this.editor.commands.splitBlock(),
            Backspace: backwards,
            'Mod-Backspace': backwards,
            'Shift-Backspace': backwards,
            'Alt-Backspace': backwards,
            Delete: forwards,
            'Mod-Delete': forwards,
            'Alt-Delete': forwards,
        };
    },
});

/** Whoever types the signs of a note gets what they stand for. `2 * 3 * 4` stays a sum. */
const TypedSigns = Extension.create({
    name: 'typedSigns',
    addInputRules() {
        const { bold, italic } = this.editor.schema.marks;
        return [
            ...(bold
                ? [
                      markInputRule({
                          find: /(?:^|\s)(\*\*([^\s*](?:[^*]*[^\s*])?)\*\*)$/,
                          type: bold,
                      }),
                  ]
                : []),
            ...(italic
                ? [markInputRule({ find: /(?:^|\s)(\*([^\s*](?:[^*]*[^\s*])?)\*)$/, type: italic })]
                : []),
        ];
    },
});

export const READER_NOTE_PARTS = [
    StarterKit.configure({
        blockquote: false,
        code: false,
        codeBlock: false,
        dropcursor: false,
        gapcursor: false,
        hardBreak: false,
        heading: false,
        horizontalRule: false,
        link: false,
        listItem: false,
        listKeymap: false,
        strike: false,
        trailingNode: false,
        underline: false,
        paragraph: { HTMLAttributes: { class: 'm-0' } },
        bulletList: { HTMLAttributes: { class: 'm-0 list-disc pl-5' } },
        orderedList: { HTMLAttributes: { class: 'm-0 list-decimal pl-5' } },
    }),
    ListLine,
    TypedSigns,
];

const toParagraph = (line: ReaderNoteLine): JSONContent => ({
    type: 'paragraph',
    content: line.runs.map((run) => ({
        type: 'text',
        text: run.text,
        marks: [
            ...(run.bold ? [{ type: 'bold' }] : []),
            ...(run.italic ? [{ type: 'italic' }] : []),
        ],
    })),
});

export const readerNoteToDocument = (lines: ReaderNoteLine[]): JSONContent => {
    const content: JSONContent[] = [];
    lines.forEach((line, index) => {
        if (line.kind === 'text') {
            content.push(toParagraph(line));
            return;
        }
        const item = {
            type: 'listItem',
            attrs: { indent: line.indent ?? '' },
            content: [toParagraph(line)],
        };
        const list = content[content.length - 1]?.content;
        if (list && isSameReaderNoteList(lines[index - 1], line)) list.push(item);
        else if (line.kind === 'bullet') content.push({ type: 'bulletList', content: [item] });
        else
            content.push({
                type: 'orderedList',
                attrs: { start: line.number ?? 1 },
                content: [item],
            });
    });
    return { type: 'doc', content };
};

const toRuns = (paragraph: NoteNode): ReaderNoteLine['runs'] =>
    paragraph.children.map(({ text = '', marks }) => ({
        text: text.replace(/\s*\n\s*/g, ' '),
        bold: marks.some((mark) => mark.type.name === 'bold'),
        italic: marks.some((mark) => mark.type.name === 'italic'),
    }));

/** The lines of a document, or of the part of one that was copied. */
export const documentToReaderNote = (content: NoteNode['content']): ReaderNoteLine[] => {
    const lines: ReaderNoteLine[] = [];
    content.forEach((node) => {
        if (!isList(node)) {
            lines.push({ kind: 'text', runs: toRuns(node) });
            return;
        }
        node.forEach((item, _offset, index) => {
            const line = {
                indent: String(item.attrs.indent ?? ''),
                runs: item.firstChild ? toRuns(item.firstChild) : [],
            };
            if (node.type.name === 'bulletList') lines.push({ ...line, kind: 'bullet' });
            else
                lines.push({
                    ...line,
                    kind: 'number',
                    number: Number(node.attrs.start ?? 1) + index,
                });
        });
    });
    return lines;
};
