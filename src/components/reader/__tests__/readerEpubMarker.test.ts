import { afterEach, expect, test } from '@jest/globals';
import type { Contents } from 'epubjs';
import { wordsInBox } from '../readerBoxWords';
import { readEpubMarkerPage } from '../readerEpubMarker';
import type { ReaderTextSelectionState } from '../readerSelection';

/**
 * A layout for a document that has none: every text node stands on a line of its own, 10 wide a letter and 20 high,
 * unless a `data-at="left,top,height"` around it says otherwise. A page is 400 wide and 200 high.
 */
const PAGE = new DOMRect(0, 0, 400, 200);
let frames: HTMLIFrameElement[] = [];

const rectOf = (node: Node, from: number, to: number) => {
    const texts: Node[] = [];
    const doc = node.ownerDocument as Document;
    const walker = doc.createTreeWalker(doc.body, 4);
    while (walker.nextNode())
        if (walker.currentNode.textContent?.trim()) texts.push(walker.currentNode);
    const [left = 0, top = texts.indexOf(node) * 20, height = 16] =
        node.parentElement?.closest('[data-at]')?.getAttribute('data-at')?.split(',').map(Number) ??
        [];
    return new DOMRect(left + from * 10, top, (to - from) * 10, height);
};
/** What the browser would know of a place, for one window. */
const layOut = (view: Window & typeof globalThis) => {
    Reflect.set(view.Range.prototype, 'getClientRects', function rects(this: Range) {
        const root = this.commonAncestorContainer;
        const walker = (root.ownerDocument as Document).createTreeWalker(root, 4);
        const nodes: Node[] = root.nodeType === 3 ? [root] : [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        return nodes.flatMap((node) => {
            if (!this.intersectsNode(node) || !node.textContent?.trim()) return [];
            const from = node === this.startContainer ? this.startOffset : 0;
            const to = node === this.endContainer ? this.endOffset : node.textContent.length;
            return to > from ? [rectOf(node, from, to)] : [];
        });
    });
    Reflect.set(view.Element.prototype, 'getBoundingClientRect', function box(this: Element) {
        const [left = 0, top = 0, width = 0, height = 0] =
            this.getAttribute('data-box')?.split(',').map(Number) ?? [];
        return new DOMRect(left, top, width, height);
    });
};
afterEach(() => {
    frames.forEach((frame) => frame.remove());
    frames = [];
});

const chapter = (html: string): Contents => {
    const frame = document.createElement('iframe');
    document.body.append(frame);
    frames.push(frame);
    frame.getBoundingClientRect = () => PAGE;
    layOut(frame.contentWindow as Window & typeof globalThis);
    const doc = frame.contentDocument as Document;
    // The test environment takes these for blocks.
    doc.head.innerHTML = '<style>b, i, span, ruby { display: inline }</style>';
    doc.body.innerHTML = html;
    return { document: doc } as unknown as Contents;
};
const read = (...chapters: Contents[]) => {
    const page = readEpubMarkerPage(chapters, PAGE, (contents, range, text) => ({
        ...({} as ReaderTextSelectionState),
        selected_text: text,
        key: `${chapters.indexOf(contents)}:${range.toString()}`,
    }));
    if (page === 'no-text') throw new Error('No text on this page.');
    return page;
};
const all = (page: ReturnType<typeof read>) => page.select(page.words.map((_, index) => index));

test('paragraphs, words in other type and loose text come in reading order', () => {
    const page = read(
        chapter('<p>One <b>bold</b> word.</p><div>Loose text<p>Inside.</p>goes on.</div>'),
    );
    expect(all(page)?.selected_text).toBe('One bold word. Loose text Inside. goes on.');
    // Four pieces of text, none of which shares a sentence with another.
    expect(new Set(page.words.map(({ sentence }) => sentence)).size).toBe(4);
});

test('a word that is partly in other type is one word', () => {
    const page = read(chapter('<p>un<i>believ</i>able news</p>'));
    expect(page.words).toHaveLength(2);
    expect(page.select([0])).toMatchObject({
        selected_text: 'unbelievable',
        key: '0:unbelievable',
    });
});

test('line breaks and cells keep words apart', () => {
    const page = read(
        chapter('<p>one<br>two</p><table><tr><td>three</td><td>four</td></tr></table>'),
    );
    expect(all(page)?.selected_text).toBe('one two three four');
});

test('readings, scripts, hidden parts and notes to the browser are no text', () => {
    const page = read(
        chapter(
            '<p lang="ja"><ruby>漢字<rt>かんじ</rt></ruby>を読む。</p><script>x</script><style>y</style><p style="display:none">no</p>',
        ),
    );
    expect(all(page)?.selected_text).toBe('漢字を読む。');
});

test('a reading inside a word neither counts nor makes a line', () => {
    const page = read(
        chapter(
            '<p lang="ja"><ruby><span data-at="0,20">漢</span><rt data-at="0,0,8">かん</rt><span data-at="10,20">字</span><rt data-at="10,0,8">じ</rt></ruby><span data-at="20,20">を読む。</span></p>',
        ),
    );
    expect(page.lines).toHaveLength(1);
    expect(all(page)?.selected_text).toBe('漢字を読む。');
});

test('text that cannot be seen is not there, but what is shown inside it is', () => {
    const page = read(
        chapter(
            '<p style="visibility:hidden">Nobody <span style="visibility:visible">sees</span> this.</p>',
        ),
    );
    expect(all(page)?.selected_text).toBe('sees');
});

test('a page with nothing but the end of a divided word has text', () => {
    const contents = chapter('<p>divided</p>');
    Reflect.set(
        (contents.document.defaultView as Window & typeof globalThis).Range.prototype,
        'getClientRects',
        () => [new DOMRect(900, 0, 50, 16), new DOMRect(0, 0, 40, 16)],
    );
    expect(read(contents).words[0]).toMatchObject({ line: -1, rest: [{ line: 0 }] });
});

test('soft hyphens are not kept', () => {
    expect(all(read(chapter('<p>har\u00adbour wall</p>')))?.selected_text).toBe('harbour wall');
});

test('paragraphs on other pages are not looked at, and words beyond the edge have no line', () => {
    const page = read(
        chapter(
            '<p data-box="900,0,400,200" data-at="900,0">elsewhere</p><p data-at="350,0">here and there</p>',
        ),
    );
    expect(all(page)?.selected_text).toBe('here and there');
    expect(page.words.map(({ line }) => line)).toEqual([0, -1, -1]);
});

test('a word in two pieces stands on one line', () => {
    const page = read(
        chapter('<p><span data-at="0,0">E</span><span data-at="10,0">very evening</span></p>'),
    );
    expect(page.words.map(({ line }) => line)).toEqual([0, 0]);
    expect(all(page)?.selected_text).toBe('Every evening');
});

test('an initial that floats, and is as high as three lines, belongs to its word and its line', () => {
    const page = read(
        chapter(
            '<p><span data-at="0,0,46" style="float:left">E</span><span data-at="10,4">very evening somebody</span><br><span data-at="10,24">counted the lamps</span></p>',
        ),
    );
    expect(page.words.map(({ line }) => line)).toEqual([0, 0, 0, 1, 1, 1]);
    expect(page.lines[0]).toMatchObject({ left: 0, top: 4, bottom: 20 });
    expect(all(page)?.selected_text).toBe('Every evening somebody counted the lamps');
});

test('a highlight lies in one chapter, also when two share the view', () => {
    const page = read(
        chapter('<p>first chapter</p>'),
        chapter('<p data-at="0,100">second one</p>'),
    );
    expect(page.words.map(({ chapter: nth }) => nth)).toEqual([0, 0, 1, 1]);
    // A box over both lights only what will be saved.
    const chosen = wordsInBox(page, { startX: 0, startY: 0, endX: 200, endY: 116 });
    expect(page.select(chosen)).toMatchObject({
        selected_text: 'first chapter',
        key: '0:first chapter',
    });
    expect(page.select([2, 3])?.key).toBe('1:second one');
    expect(page.select([])).toBeNull();
});

test('vertical lines change places with horizontal ones', () => {
    const contents = chapter('<p data-at="200,0">縦</p>');
    contents.document.body.style.setProperty('writing-mode', 'vertical-rl');
    const page = read(contents);
    expect(page.isVertical).toBe(true);
    expect(page.lines[0]).toMatchObject({ left: 0, top: 200 });
});

test('a picture has no text', () => {
    expect(readEpubMarkerPage([chapter('<svg><text>drawn</text></svg>')], PAGE, () => null)).toBe(
        'no-text',
    );
    expect(readEpubMarkerPage([], PAGE, () => null)).toBe('no-text');
});
