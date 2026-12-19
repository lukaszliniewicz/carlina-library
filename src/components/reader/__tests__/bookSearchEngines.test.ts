import { describe, expect, it, jest } from '@jest/globals';
import { epubSearch, pdfSearch } from '../bookSearchEngines';
import type { SearchBook } from '../bookSearchTypes';
import type { TextContent, TextItem } from 'pdfjs-dist/types/src/display/api';
import type Section from 'epubjs/types/section';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing bookSearchEngines fixture value.');
    return value;
}

const textItem = (str: string, values: Partial<TextItem> = {}): TextItem => ({
    str,
    dir: 'ltr',
    transform: [1, 0, 0, 1, 0, 0],
    width: 1,
    height: 1,
    fontName: 'Fixture',
    hasEOL: false,
    ...values,
});
const textContent = (items: TextContent['items']): TextContent => ({
    items,
    styles: {},
    lang: null,
});
const spine = (sections: Pick<Section, 'url' | 'cfiFromRange'>[]) => ({
    each: (visit: (section: Pick<Section, 'url' | 'cfiFromRange'>) => void) =>
        sections.forEach(visit),
});

describe('whole-book search', () => {
    it('uses original Unicode offsets and literal punctuation for EPUB ranges', async () => {
        const doc = new DOMParser().parseFromString(
            '<html><body><p>İstanbul and A+B. <em>A+B</em></p></body></html>',
            'text/html',
        );
        const ranges: string[] = [];
        const book = {
            load: jest.fn(async () => doc),
            spine: spine([
                {
                    url: 'chapter.xhtml',
                    cfiFromRange: (range: Range) => {
                        ranges.push(range.toString());
                        return 'cfi';
                    },
                },
            ]),
        };
        const update = jest.fn<Parameters<SearchBook>[2]>();
        await epubSearch(book)('a+b', new AbortController().signal, update);
        expect(ranges).toEqual(['A+B', 'A+B']);
        expect(required(update.mock.calls[0])[0]).toHaveLength(2);
    });
    it('searches PDF text progressively and stops without loading another page after cancellation', async () => {
        const controller = new AbortController();
        const getPage = jest.fn(async () => ({
            getTextContent: async () => textContent([textItem('Needle')]),
        }));
        const update = jest.fn(() => controller.abort());
        await pdfSearch({ numPages: 100, getPage })('needle', controller.signal, update);
        expect(getPage).toHaveBeenCalledTimes(1);
        expect(update.mock.calls).toHaveLength(1);
    });
    it('caps matches before loading the rest of a large book', async () => {
        const getPage = jest.fn(async () => ({
            getTextContent: async () => textContent([textItem('word '.repeat(500))]),
        }));
        let count = 0;
        await pdfSearch({ numPages: 600, getPage })(
            'word',
            new AbortController().signal,
            (results) => {
                count = results.length;
            },
        );
        expect(count).toBe(200);
        expect(getPage).toHaveBeenCalledTimes(1);
    });
    it('keeps a long PDF book’s text for a repeated search instead of re-extracting it', async () => {
        const pages = 20;
        const getPage = jest.fn(async (number: number) => ({
            getTextContent: async () => textContent([textItem(`page ${number} needle`)]),
        }));
        const search = pdfSearch({ numPages: pages, getPage });
        await search('needle', new AbortController().signal, jest.fn<Parameters<SearchBook>[2]>());
        await search('needle', new AbortController().signal, jest.fn<Parameters<SearchBook>[2]>());
        expect(getPage).toHaveBeenCalledTimes(pages);
    });
    it('reuses extracted PDF text and maps ligatures and broken words to original items', async () => {
        const getPage = jest.fn(async () => ({
            getTextContent: async () =>
                textContent([textItem('The ofﬁce and free-', { hasEOL: true }), textItem('dom.')]),
        }));
        const search = pdfSearch({ numPages: 1, getPage });
        const office = jest.fn<Parameters<SearchBook>[2]>(),
            freedom = jest.fn<Parameters<SearchBook>[2]>();
        await search('office', new AbortController().signal, office);
        await search('freedom', new AbortController().signal, freedom);
        expect(getPage).toHaveBeenCalledTimes(1);
        const officeLocator = required(office.mock.calls[0])?.[0][0]?.locator;
        const freedomLocator = required(freedom.mock.calls[0])?.[0][0]?.locator;
        if (officeLocator?.format !== 'pdf' || freedomLocator?.format !== 'pdf')
            throw new Error('Expected native PDF search results');
        expect(officeLocator.search_ranges).toEqual([{ index: 0, start: 4, end: 9 }]);
        expect(freedomLocator.search_ranges).toEqual([
            { index: 0, start: 14, end: 19 },
            { index: 1, start: 0, end: 3 },
        ]);
    });
    it('keeps EPUB block boundaries and chapter labels while reusing raw XML', async () => {
        const doc = new DOMParser().parseFromString(
            '<html><body><h2>Chapter Two</h2><p>Hello</p><p><em>world</em>.</p></body></html>',
            'text/html',
        );
        const ranges: string[] = [];
        const load = jest.fn(async () => doc);
        const search = epubSearch({
            load,
            spine: spine([
                {
                    url: 'two.xhtml',
                    cfiFromRange: (range: Range) => {
                        ranges.push(range.toString());
                        return 'cfi';
                    },
                },
            ]),
        });
        const update = jest.fn<Parameters<SearchBook>[2]>();
        await search('helloworld', new AbortController().signal, update);
        expect(required(update.mock.calls[0])[0]).toHaveLength(0);
        await search('hello world', new AbortController().signal, update);
        expect(load).toHaveBeenCalledTimes(1);
        expect(ranges).toEqual(['Helloworld']);
        expect(required(required(update.mock.calls[1])[0][0]).label).toBe('Chapter Two');
    });
    it.each([
        { name: 'adjacent', transform: [1, 0, 0, 10, 50, 20], query: 'helloworld', spans: 2 },
        { name: 'separated', transform: [1, 0, 0, 10, 80, 20], query: 'hello world', spans: 2 },
        { name: 'absent geometry', transform: [], query: 'hello world', spans: 2 },
    ])('preserves PDF word boundaries for $name geometry', async ({ transform, query, spans }) => {
        const getPage = jest.fn(async () => ({
            getTextContent: async () =>
                textContent([
                    { type: 'beginMarkedContent', id: 'mc' },
                    textItem('Hello', { width: 50, height: 10, transform: [1, 0, 0, 10, 0, 20] }),
                    textItem('world', { width: 50, height: 10, transform }),
                ]),
        }));
        const update = jest.fn<Parameters<SearchBook>[2]>();
        await pdfSearch({ numPages: 1, getPage })(query, new AbortController().signal, update);
        const locator = required(update.mock.calls[0])?.[0][0]?.locator;
        if (locator?.format !== 'pdf') throw new Error('Expected a native PDF match');
        expect(locator.search_ranges).toHaveLength(spans);
        expect(locator.search_ranges.map((range) => range.index)).toEqual([1, 2]);
    });
    it('raw EPUB search does not prepare sections and stops at 200 matches', async () => {
        const doc = new DOMParser().parseFromString(
            '<html><body><p>' + 'word '.repeat(500) + '</p></body></html>',
            'text/html',
        );
        const section = { url: 'chapter.xhtml', cfiFromRange: () => 'cfi', load: jest.fn() };
        const load = jest.fn(async () => doc);
        const update = jest.fn<Parameters<SearchBook>[2]>();
        await epubSearch({ load, spine: spine([section, { ...section, url: 'next.xhtml' }]) })(
            'word',
            new AbortController().signal,
            update,
        );
        expect(load).toHaveBeenCalledTimes(1);
        expect(section.load).not.toHaveBeenCalled();
        expect(required(update.mock.calls[0])?.[0]).toHaveLength(200);
    });
    it('a cancelled held EPUB XML read cannot scan or publish results', async () => {
        const controller = new AbortController();
        const doc = new DOMParser().parseFromString(
            '<html><body>needle</body></html>',
            'text/html',
        );
        const walk = jest.spyOn(doc, 'createTreeWalker');
        let finish!: (doc: Document) => void;
        const load = jest.fn(
            () =>
                new Promise<Document>((resolve) => {
                    finish = resolve;
                }),
        );
        const update = jest.fn<Parameters<SearchBook>[2]>();
        const search = epubSearch({
            load,
            spine: spine([{ url: 'chapter.xhtml', cfiFromRange: () => 'cfi' }]),
        });
        const result = search('needle', controller.signal, update);
        controller.abort();
        finish(doc);
        await result;
        expect(walk).not.toHaveBeenCalled();
        expect(update).not.toHaveBeenCalled();
        expect(load).toHaveBeenCalledTimes(1);
    });
    it('an object labelled as a Document cannot supply EPUB text', async () => {
        const walk = jest.fn();
        const load = jest.fn(async () => ({ nodeType: 9, createTreeWalker: walk }));
        const update = jest.fn<Parameters<SearchBook>[2]>();
        const search = epubSearch({
            load,
            spine: spine([{ url: 'chapter.xhtml', cfiFromRange: () => 'cfi' }]),
        });
        await expect(search('needle', new AbortController().signal, update)).rejects.toThrow(
            'reader_search_document_unavailable',
        );
        expect(walk).not.toHaveBeenCalled();
        expect(update).not.toHaveBeenCalled();
    });
    it('an already cancelled EPUB search does not inspect a retired spine', async () => {
        const controller = new AbortController();
        controller.abort();
        const each = jest.fn();
        const load = jest.fn(async () => ({}));
        await epubSearch({ load, spine: { each } })('needle', controller.signal, jest.fn());
        expect(each).not.toHaveBeenCalled();
        expect(load).not.toHaveBeenCalled();
    });
    it('reports PDF pages with no text, and EPUB search never does', async () => {
        const pages = [[textItem('Needle')], [], [textItem('  ')], [textItem('needle')]];
        const getPage = jest.fn(async (number: number) => ({
            getTextContent: async () => textContent(pages[number - 1] || []),
        }));
        const update = jest.fn<Parameters<SearchBook>[2]>();
        await pdfSearch({ numPages: 4, getPage })('needle', new AbortController().signal, update);
        const last = required(update.mock.calls[update.mock.calls.length - 1]);
        expect(last.slice(1)).toEqual([4, 4, 2]);
        expect(last[0]).toHaveLength(2);

        const doc = new DOMParser().parseFromString('<p>needle</p>', 'text/html');
        const epubUpdate = jest.fn<Parameters<SearchBook>[2]>();
        await epubSearch({
            load: jest.fn(async () => doc),
            spine: spine([{ url: 'chapter.xhtml', cfiFromRange: () => 'cfi' }]),
        })('needle', new AbortController().signal, epubUpdate);
        expect(required(epubUpdate.mock.calls[0])[3]).toBeUndefined();
    });
});
