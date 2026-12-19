import { expect, test } from '@jest/globals';
import { hitsSavedEpubHighlight, mapEpubTocEntries } from '../readerEpubNavigation';

test('canonical SDK navigation preserves hierarchy, generated IDs and trimmed labels/hrefs', () => {
    expect(
        mapEpubTocEntries([
            {
                id: 'sdk-id',
                label: ' Part one ',
                href: ' chapter.xhtml#one ',
                subitems: [{ label: ' Section ', href: 'chapter.xhtml#two' }],
            },
        ]),
    ).toEqual([
        {
            id: 'epub-toc-0',
            label: 'Part one',
            locator: { format: 'epub', href: 'chapter.xhtml#one' },
            children: [
                {
                    id: 'epub-toc-0-0',
                    label: 'Section',
                    locator: { format: 'epub', href: 'chapter.xhtml#two' },
                    children: [],
                },
            ],
        },
    ]);
});

test('a non-navigable parent is plain text with no borrowed location, and blank labels retain existing fallbacks', () => {
    const tree = mapEpubTocEntries([
        { label: '', href: null, subitems: [null, { label: '', href: 'chapter.xhtml' }] },
    ]);
    expect(tree).toEqual([
        {
            id: 'epub-toc-0',
            label: 'Untitled section',
            locator: null,
            children: [
                {
                    id: 'epub-toc-0-1',
                    label: 'chapter.xhtml',
                    locator: { format: 'epub', href: 'chapter.xhtml' },
                    children: [],
                },
            ],
        },
    ]);
});

test.each([null, undefined, '', 1, true, {}, { href: 'chapter.xhtml' }])(
    'non-array navigation is absent: %p',
    (input) => expect(mapEpubTocEntries(input)).toEqual([]),
);

test('malformed nodes are omitted without renumbering surviving link identities', () => {
    const tree = mapEpubTocEntries([
        null,
        [],
        3,
        { href: 4, label: false },
        { href: 'later.xhtml' },
    ]);
    expect(tree).toEqual([
        {
            id: 'epub-toc-4',
            label: 'later.xhtml',
            locator: { format: 'epub', href: 'later.xhtml' },
            children: [],
        },
    ]);
});

test('SDK-normalized fields replace unused url, cfi, title and children reconstructions', () => {
    expect(
        mapEpubTocEntries([
            {
                url: 'old.xhtml',
                title: 'Old',
                text: 'Old text',
                cfi: 'epubcfi(/6/2!/4)',
                epubcfi: 'old',
                children: [{ href: 'ignored.xhtml' }],
            },
        ]),
    ).toEqual([]);
    expect(
        mapEpubTocEntries([
            {
                href: 'current.xhtml',
                title: 'Old title',
                cfi: 'old',
                children: [{ href: 'ignored.xhtml' }],
            },
        ]),
    ).toEqual([
        {
            id: 'epub-toc-0',
            label: 'current.xhtml',
            locator: { format: 'epub', href: 'current.xhtml' },
            children: [],
        },
    ]);
});

test('a point on a saved highlight line is found among the marks epub.js draws', () => {
    const surface = document.createElement('div');
    surface.innerHTML =
        '<svg><g class="free-library-epub-highlight"><rect></rect><rect></rect></g><g class="search"><rect></rect></g></svg>';
    const [first, second, other] = Array.from(surface.querySelectorAll('rect'));
    const place = (element: Element | undefined, box: DOMRect) =>
        element && Object.defineProperty(element, 'getBoundingClientRect', { value: () => box });
    place(first, new DOMRect(20, 100, 200, 20));
    place(second, new DOMRect(20, 124, 80, 20));
    place(other, new DOMRect(0, 300, 300, 20));
    expect(hitsSavedEpubHighlight(surface, 150, 110)).toBe(true);
    expect(hitsSavedEpubHighlight(surface, 60, 130)).toBe(true);
    // Beside the shorter second line, and on a mark that is not a saved highlight.
    expect(hitsSavedEpubHighlight(surface, 150, 130)).toBe(false);
    expect(hitsSavedEpubHighlight(surface, 150, 310)).toBe(false);
});
