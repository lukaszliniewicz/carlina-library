import { describe, expect, jest, test } from '@jest/globals';
import {
    createEpubNoteController,
    isEpubNoteReference,
    readEpubNoteContent,
    resolveEpubNoteTarget,
    type EpubNoteBook,
    type EpubNoteState,
} from '../epubNotes';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null) throw new Error('Missing epubNotes fixture value.');
    return value;
}

const makeDoc = (html: string) => {
    const doc = document.implementation.createHTMLDocument('Fixture');
    doc.body.innerHTML = html;
    return doc;
};
const fixture = () => {
    const source = makeDoc(
        '<p>Reading <a href="notes.xhtml#n1" role="doc-noteref" aria-label="Note 1">1</a></p><aside id="local">Local note</aside>',
    );
    const notes = makeDoc(
        '<aside id="n1" role="doc-footnote"><p>A <em>useful</em> note.</p><a role="doc-backlink" href="chapter.xhtml">Back</a></aside>',
    );
    const chapters = [
        { href: 'Text/chapter.xhtml', document: source },
        { href: 'Text/notes.xhtml', document: notes },
    ];
    const book: EpubNoteBook = {
        archived: true,
        spine: { spineItems: chapters, get: (index) => chapters[index] },
    };
    return {
        source,
        notes,
        book,
        contents: { document: source, sectionIndex: 0 },
        link: source.querySelector('a')!,
    };
};
const flush = async () => {
    await Promise.resolve();
    await Promise.resolve();
    await Promise.resolve();
};

describe('EPUB note target and content boundary', () => {
    test('unwraps a note list item while preserving lists inside the note', () => {
        const doc = makeDoc('<ol><li id="note">A note<ul><li>A nested point</li></ul></li></ol>');
        const result = readEpubNoteContent(doc.querySelector('#note')!);
        expect(result.content).toEqual([
            {
                tag: 'div',
                children: [
                    'A note',
                    { tag: 'ul', children: [{ tag: 'li', children: ['A nested point'] }] },
                ],
            },
        ]);
    });

    test('recognizes EPUB and ARIA note references without ordinary links or backlinks', () => {
        const doc = makeDoc(
            '<a href="#n" epub:type="noteref">1</a><a href="#n" role="doc-noteref">2</a><a href="#chapter">Chapter</a><a href="#fn1" role="doc-backlink">1</a><sup><a href="#fn1">3</a></sup>',
        );
        expect(Array.from(doc.querySelectorAll('a')).map(isEpubNoteReference)).toEqual([
            true,
            true,
            false,
            false,
            true,
        ]);
    });
    test('resolves relative cross-chapter and same-document targets inside the book', () => {
        const { book, contents } = fixture();
        expect(resolveEpubNoteTarget(book, contents, 'notes.xhtml#n1')?.href).toBe(
            'Text/notes.xhtml#n1',
        );
        expect(resolveEpubNoteTarget(book, contents, '#local')?.sameDocument).toBe(true);
    });
    test.each([
        'https://outside.invalid/note#n',
        '//outside.invalid/#n',
        'javascript:void(0)',
        'data:text/html,note#n',
        'missing.xhtml#n',
        'notes.xhtml?fetch=1#n',
        'notes.xhtml',
        '#%zz',
    ])('rejects undeclared or unsafe note target: %s', (href) => {
        const { book, contents } = fixture();
        expect(resolveEpubNoteTarget(book, contents, href)).toBeNull();
    });
    test('allows declared non-spine XHTML notes, not arbitrary manifest resources', () => {
        const { book, contents } = fixture();
        book.packaging = {
            manifest: {
                appendix: { href: 'Text/appendix.xhtml', type: 'application/xhtml+xml' },
                image: { href: 'Text/image.svg', type: 'image/svg+xml' },
            },
        };
        expect(resolveEpubNoteTarget(book, contents, 'appendix.xhtml#n')?.href).toBe(
            'Text/appendix.xhtml#n',
        );
        expect(resolveEpubNoteTarget(book, contents, 'image.svg#n')).toBeNull();
    });
    test('preserves basic rich text without scripts, media, events, styling, or backlinks', () => {
        const doc = makeDoc(
            '<aside><p onclick="bad()" style="position:fixed">A <em>note</em> &amp; facts.</p><script>bad()</script><style>body{display:none}</style><iframe src="https://outside.invalid"></iframe><img src="https://outside.invalid/track" alt="Diagram"><a href="javascript:bad()">unsafe</a><a href="https://example.org/">source</a><a role="doc-backlink" href="#ref">back</a></aside>',
        );
        const result = readEpubNoteContent(doc.querySelector('aside')!);
        const text = JSON.stringify(result.content);
        expect(text).toContain('note');
        expect(text).toContain('Diagram');
        expect(text).toContain('https://example.org/');
        expect(text).not.toMatch(
            /bad\(|onclick|position|iframe|track|doc-backlink|javascript|"script"/,
        );
        expect(result.truncated).toBe(false);
    });
    test('includes image alternatives in the same text budget', () => {
        const doc = makeDoc(
            '<aside>' +
                Array.from({ length: 30 }, () => '<img alt="' + 'x'.repeat(1000) + '">').join('') +
                '</aside>',
        );
        const result = readEpubNoteContent(doc.querySelector('aside')!);
        expect(result.truncated).toBe(true);
        expect(JSON.stringify(result.content).length).toBeLessThan(20200);
    });
    test('stops before visiting siblings beyond the node budget', () => {
        const doc = makeDoc('<aside>' + '<span></span>'.repeat(2100) + '</aside>');
        const late = doc.querySelector('aside')!.lastElementChild!;
        const read = jest.spyOn(late, 'getAttribute');
        const result = readEpubNoteContent(doc.querySelector('aside')!);
        expect(result.truncated).toBe(true);
        expect(read).not.toHaveBeenCalled();
    });
    test('bounds oversized note content', () => {
        const doc = makeDoc('<aside>' + 'x'.repeat(30000) + '</aside>');
        const result = readEpubNoteContent(doc.querySelector('aside')!);
        expect(result.truncated).toBe(true);
        expect(JSON.stringify(result.content).length).toBeLessThan(20200);
    });
});

describe('EPUB note click lifecycle', () => {
    test('intercepts before navigation, returns content, and detaches cleanly', async () => {
        const { book, contents, link } = fixture();
        const change = jest.fn<(note: EpubNoteState | null) => void>();
        const controller = createEpubNoteController(book, change);
        const navigate = jest.fn();
        link.onclick = navigate;
        controller.attach(contents);
        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        link.dispatchEvent(click);
        await flush();
        expect(click.defaultPrevented).toBe(true);
        expect(navigate).not.toHaveBeenCalled();
        expect(required(change.mock.calls[0])[0]?.status).toBe('loading');
        expect(change.mock.calls.at(-1)?.[0]?.status).toBe('ready');
        expect(JSON.stringify(change.mock.calls.at(-1)?.[0]?.content)).toContain('useful');
        controller.dispose();
        link.click();
        expect(navigate).toHaveBeenCalledTimes(1);
    });
    test('modified clicks retain native behavior', () => {
        const { book, contents, link } = fixture();
        const change = jest.fn();
        const controller = createEpubNoteController(book, change);
        controller.attach(contents);
        const event = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true });
        link.dispatchEvent(event);
        expect(event.defaultPrevented).toBe(false);
        expect(change).not.toHaveBeenCalled();
        controller.dispose();
    });
    test('missing notes surface an error without navigation', async () => {
        const { book, contents, link } = fixture();
        link.setAttribute('href', 'notes.xhtml#missing');
        const change = jest.fn<(note: EpubNoteState | null) => void>();
        const controller = createEpubNoteController(book, change);
        controller.attach(contents);
        link.click();
        await flush();
        expect(change.mock.calls.at(-1)?.[0]?.status).toBe('error');
        expect(change.mock.calls.at(-1)?.[0]?.target).toBe('Text/notes.xhtml#missing');
        controller.dispose();
    });
    test('an asynchronous section uses its retained document even from another frame', async () => {
        const { book, contents, link } = fixture();
        const section = book.spine?.get?.(1);
        if (!section) throw new Error('Missing note section fixture');
        const frame = document.createElement('iframe');
        document.body.appendChild(frame);
        const doc = frame.contentDocument;
        if (!doc) throw new Error('Missing frame document');
        doc.body.innerHTML = '<aside id="n1">Frame note</aside>';
        section.document = undefined;
        section.load = async () => {
            section.document = doc;
            return doc.documentElement;
        };
        book.load = async () => doc;
        const change = jest.fn<(note: EpubNoteState | null) => void>();
        const controller = createEpubNoteController(book, change);
        try {
            controller.attach(contents);
            link.click();
            await flush();
            expect(change.mock.calls.at(-1)?.[0]).toMatchObject({
                status: 'ready',
                content: ['Frame note'],
            });
        } finally {
            controller.dispose();
            frame.remove();
        }
    });
    test.each(['document', 'element', 'malformed'] as const)(
        'admits an awaited section %s result without trusting a declared Document',
        async (kind) => {
            const { book, contents, link, notes } = fixture();
            const section = book.spine?.get?.(1);
            if (!section) throw new Error('Missing note section fixture');
            section.document = undefined;
            const read = jest.fn(() => notes.getElementById('n1'));
            section.load = async () =>
                kind === 'document'
                    ? notes
                    : kind === 'element'
                      ? notes.documentElement
                      : { nodeType: 9, getElementById: read };
            book.load = async () => notes;
            const change = jest.fn<(note: EpubNoteState | null) => void>();
            const controller = createEpubNoteController(book, change);
            controller.attach(contents);
            link.click();
            await flush();
            expect(change.mock.calls.at(-1)?.[0]?.status).toBe(
                kind === 'malformed' ? 'error' : 'ready',
            );
            expect(read).not.toHaveBeenCalled();
            controller.dispose();
        },
    );
    test('a declared non-spine note loads its archive XML document', async () => {
        const { book, contents, link, notes } = fixture();
        link.setAttribute('href', 'appendix.xhtml#n1');
        book.packaging = {
            manifest: {
                appendix: { href: 'Text/appendix.xhtml', type: 'application/xhtml+xml' },
            },
        };
        book.resolve = (href) => '/' + href;
        const load = jest.fn<(href: string) => Promise<unknown>>().mockResolvedValue(notes);
        book.load = load;
        const change = jest.fn<(note: EpubNoteState | null) => void>();
        const controller = createEpubNoteController(book, change);
        controller.attach(contents);
        link.click();
        await flush();
        expect(load).toHaveBeenCalledWith('/Text/appendix.xhtml');
        expect(change.mock.calls.at(-1)?.[0]?.status).toBe('ready');
        controller.dispose();
    });
    test('closing while a chapter loads prevents a stale popup from reopening', async () => {
        const { book, contents, link, notes } = fixture();
        let finish!: (doc: Document) => void;
        const deferred = new Promise<Document>((resolve) => {
            finish = resolve;
        });
        const section = required(book.spine?.spineItems?.[1]);
        section.document = undefined;
        section.load = () => deferred;
        book.load = () => deferred;
        const change = jest.fn<(note: EpubNoteState | null) => void>();
        const controller = createEpubNoteController(book, change);
        controller.attach(contents);
        link.click();
        controller.close();
        finish(notes);
        await flush();
        expect(change.mock.calls.map((call) => call[0]?.status || null)).toEqual(['loading', null]);
        controller.dispose();
    });
});
