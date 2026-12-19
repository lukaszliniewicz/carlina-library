import { expect, jest, test } from '@jest/globals';
import { activeSearchHitBox, epubSearchHighlights, pdfSearchText } from '../bookSearchHighlights';
import type { BookSearchResult } from '../bookSearchTypes';

const pdfHit = (page: number, index: number, start: number, end: number): BookSearchResult => ({
    label: 'Page match',
    excerpt: 'Matched text',
    locator: { format: 'pdf', page, search_ranges: [{ index, start, end }] },
});

test('PDF text escapes every source fragment while marking the exact active span', () => {
    expect(
        pdfSearchText('<A&B> "x"', 3, 2, {
            results: [pdfHit(2, 3, 1, 4)],
            activeIndex: 0,
        }),
    ).toBe(
        '&lt;<mark class="fl-reader-search-hit fl-reader-search-hit-active">A&amp;B</mark>&gt; &quot;x&quot;',
    );
});

test('PDF painting sorts disjoint spans and skips overlaps and out-of-text ranges', () => {
    expect(
        pdfSearchText('abcdef', 0, 1, {
            results: [
                pdfHit(1, 0, 4, 6),
                pdfHit(1, 0, 0, 2),
                pdfHit(1, 0, 1, 3),
                pdfHit(1, 0, 5, 10),
            ],
            activeIndex: 0,
        }),
    ).toBe(
        '<mark class="fl-reader-search-hit">ab</mark>cd<mark class="fl-reader-search-hit fl-reader-search-hit-active">ef</mark>',
    );
});

test('other pages, text items and EPUB results do not paint this PDF span', () => {
    expect(
        pdfSearchText('<safe>', 0, 1, {
            results: [
                pdfHit(2, 0, 0, 2),
                pdfHit(1, 2, 0, 2),
                {
                    label: 'EPUB match',
                    excerpt: 'Other engine',
                    locator: { format: 'epub', cfi: 'cfi' },
                },
            ],
            activeIndex: 1,
        }),
    ).toBe('&lt;safe&gt;');
});

const epubHit = (cfi: string): BookSearchResult => ({
    label: 'Section match',
    excerpt: 'Matched text',
    locator: { format: 'epub', cfi },
});
const chapter = () => {
    const frame = document.createElement('iframe');
    document.body.append(frame);
    const doc = frame.contentDocument;
    const view = frame.contentWindow;
    if (!doc || !view) throw new Error('Missing native frame fixture');
    doc.body.textContent = 'needle later';
    const text = doc.body.firstChild;
    if (!text) throw new Error('Missing native text fixture');
    const range = doc.createRange();
    range.setStart(text, 0);
    range.setEnd(text, 6);
    const active = doc.createRange();
    active.setStart(text, 7);
    active.setEnd(text, 12);
    const foreign = document.createRange();
    foreign.selectNodeContents(document.body);
    const ranges = new Map([
        ['first', range],
        ['active', active],
        ['foreign', foreign],
    ]);
    const getRange = jest.fn((cfi: string): Range => {
        const found = ranges.get(cfi);
        if (!found) throw new Error('Not a visible range');
        return found;
    });
    return { frame, doc, view, text, range, active, getRange };
};

test('native EPUB highlights retain receiver, exact ranges and text identity, then clear', () => {
    const fixture = chapter();
    const { frame, doc, view, text, range, active, getRange } = fixture;
    class HighlightFixture {
        constructor(...ranges: Range[]) {
            this.ranges = ranges;
        }
        ranges: Range[];
    }
    const registry = new Map<string, unknown>();
    const store = jest.spyOn(registry, 'set');
    const remove = jest.spyOn(registry, 'delete');
    Object.defineProperty(view, 'CSS', { configurable: true, value: { highlights: registry } });
    Object.defineProperty(view, 'Highlight', { configurable: true, value: HighlightFixture });
    const highlights = {
        results: [epubHit('first'), epubHit('active'), epubHit('foreign'), epubHit('unavailable')],
        activeIndex: 1,
    };
    try {
        epubSearchHighlights({ getRange }, [{ document: doc }], highlights);
        const normal = registry.get('fl-search');
        const selected = registry.get('fl-search-active');
        if (!(normal instanceof HighlightFixture) || !(selected instanceof HighlightFixture))
            throw new Error('Missing native highlight construction');
        expect(normal.ranges).toEqual([range]);
        expect(selected.ranges).toEqual([active]);
        expect(store.mock.contexts.every((receiver) => receiver === registry)).toBe(true);
        expect(remove.mock.contexts.every((receiver) => receiver === registry)).toBe(true);
        expect(doc.body.firstChild).toBe(text);
        expect(doc.body.textContent).toBe('needle later');
        expect(doc.querySelector('[data-fl-search-overlays]')).toBeNull();
        epubSearchHighlights({ getRange }, [{ document: doc }], highlights);
        expect(doc.querySelectorAll('#fl-search-styles')).toHaveLength(1);
        epubSearchHighlights({ getRange }, [{ document: doc }], { results: [], activeIndex: -1 });
        expect(registry.size).toBe(0);
    } finally {
        frame.remove();
    }
});

test.each(['missing', 'throwing'] as const)(
    'EPUB fallback for %s native highlights preserves text and retires layers',
    (mode) => {
        const { frame, doc, view, text, range, getRange } = chapter();
        Object.defineProperty(range, 'getClientRects', {
            value: () => [new DOMRect(10, 20, 30, 40)],
        });
        const registry = new Map<string, unknown>([
            ['fl-search', 'old'],
            ['fl-search-active', 'old'],
        ]);
        Object.defineProperty(view, 'CSS', { configurable: true, value: { highlights: registry } });
        Object.defineProperty(view, 'Highlight', {
            configurable: true,
            value:
                mode === 'missing'
                    ? undefined
                    : class {
                          constructor() {
                              throw new Error('unavailable');
                          }
                      },
        });
        const highlights = { results: [epubHit('first')], activeIndex: 0 };
        try {
            epubSearchHighlights({ getRange }, [{ document: doc }], highlights);
            const layer = doc.querySelector('[data-fl-search-overlays]');
            if (!layer) throw new Error('Missing passive fallback layer');
            expect(view.getComputedStyle(layer).pointerEvents).toBe('none');
            expect(layer.querySelectorAll('span')).toHaveLength(1);
            expect(registry.size).toBe(0);
            expect(doc.body.firstChild).toBe(text);
            expect(doc.body.textContent).toBe('needle later');
            epubSearchHighlights({ getRange }, [{ document: doc }], highlights);
            expect(layer.isConnected).toBe(false);
            expect(doc.querySelectorAll('[data-fl-search-overlays]')).toHaveLength(1);
            epubSearchHighlights({ getRange }, [{ document: doc }], {
                results: [],
                activeIndex: -1,
            });
            expect(doc.querySelector('[data-fl-search-overlays]')).toBeNull();
        } finally {
            frame.remove();
        }
    },
);

test('the active match is found on a PDF page and inside an EPUB chapter frame', () => {
    const place = (element: Element | null | undefined, box: DOMRect) =>
        element &&
        Object.defineProperty(element, 'getBoundingClientRect', {
            configurable: true,
            value: () => box,
        });
    const shell = document.createElement('div');
    shell.innerHTML =
        '<mark class="fl-reader-search-hit">other</mark><mark class="fl-reader-search-hit-active">wo</mark><mark class="fl-reader-search-hit-active">rd</mark>';
    document.body.append(shell);
    const [, first, second] = Array.from(shell.querySelectorAll('mark'));
    place(first, new DOMRect(100, 200, 20, 18));
    place(second, new DOMRect(10, 220, 30, 18));
    // Two marks for a match broken over a line end: one box around both.
    expect(activeSearchHitBox(shell)).toEqual({ left: 10, top: 200, right: 120, bottom: 238 });

    shell.innerHTML = '<iframe></iframe>';
    const frame = shell.querySelector('iframe')!;
    place(frame, new DOMRect(300, 50, 400, 600));
    const doc = frame.contentDocument!;
    doc.body.innerHTML = '<span data-fl-search-match="active"></span>';
    place(doc.querySelector('span'), new DOMRect(20, 40, 50, 18));
    // Frame coordinates are moved into the reader's.
    expect(activeSearchHitBox(shell)).toEqual({ left: 320, top: 90, right: 370, bottom: 108 });
    // A match scrolled out of view has no place to avoid.
    place(doc.querySelector('span'), new DOMRect(2000, 40, 50, 18));
    expect(activeSearchHitBox(shell)).toBeNull();
    shell.remove();
});
