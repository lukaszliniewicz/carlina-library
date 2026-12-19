import { describe, expect, test } from '@jest/globals';
import type { ReaderContentEntry } from '../readerNavigationTypes';
import {
    READER_PLACE_CHAPTER_MAX,
    readerChapterFor,
    readerContentEntryFor,
    readerPlaceDetail,
    savedReaderChapter,
    withReaderPlaceChapter,
} from '../readerPlace';

const entry = (
    label: string,
    locator: unknown,
    children: ReaderContentEntry[] = [],
): ReaderContentEntry => ({ id: label, label, locator, children });
const epub = (href: string) => ({ href });
const pdf = (page: number) => ({ page });

describe('readerChapterFor', () => {
    const contents = [
        entry('One', epub('text/ch1.xhtml#a'), [entry('One b', epub('text/ch1.xhtml#b'))]),
        entry('Two', epub('text/ch2.xhtml')),
        entry('Four', epub('text/ch4.xhtml')),
    ];

    test('EPUB uses the first entry for the document, ignoring fragments', () => {
        expect(readerChapterFor('epub', epub('text/ch1.xhtml#x'), contents)).toBe('One');
        expect(readerChapterFor('epub', epub('text/ch2.xhtml#z'), contents)).toBe('Two');
    });

    test('EPUB falls back to the nearest earlier document in the spine', () => {
        const spine = ['text/ch1.xhtml', 'text/ch2.xhtml', 'text/ch3.xhtml', 'text/ch4.xhtml'];
        expect(readerChapterFor('epub', epub('text/ch3.xhtml'), contents, spine)).toBe('Two');
    });

    test('EPUB with no match gives an empty label', () => {
        expect(readerChapterFor('epub', epub('text/ch3.xhtml'), contents)).toBe('');
        expect(readerChapterFor('epub', epub('text/ch0.xhtml'), contents, ['text/ch0.xhtml'])).toBe(
            '',
        );
        expect(readerChapterFor('epub', {}, contents)).toBe('');
    });

    test('PDF takes the greatest page not after the current one, last in pre-order on ties', () => {
        const outline = [
            entry('A', pdf(1), [entry('A1', pdf(5)), entry('A2', pdf(5))]),
            entry('B', pdf(9)),
            entry('Pageless', {}),
        ];
        expect(readerChapterFor('pdf', pdf(7), outline)).toBe('A2');
        expect(readerChapterFor('pdf', pdf(4), outline)).toBe('A');
        expect(readerChapterFor('pdf', pdf(20), outline)).toBe('B');
    });

    test('PDF before the first entry or without a page is empty', () => {
        const outline = [entry('B', pdf(3))];
        expect(readerChapterFor('pdf', pdf(2), outline)).toBe('');
        expect(readerChapterFor('pdf', {}, outline)).toBe('');
    });

    test('a saved chapter wins', () => {
        expect(readerChapterFor('pdf', { page: 9, chapter: ' Saved ' }, [entry('B', pdf(3))])).toBe(
            'Saved',
        );
    });
});

describe('chapter normalisation', () => {
    test('collapses whitespace and cuts to the maximum', () => {
        expect(savedReaderChapter({ chapter: '  a \n\t b  ' })).toBe('a b');
        expect(savedReaderChapter({ chapter: 'x'.repeat(500) })).toHaveLength(
            READER_PLACE_CHAPTER_MAX,
        );
        expect(savedReaderChapter({ chapter: 5 })).toBe('');
        expect(savedReaderChapter(null)).toBe('');
    });

    test('cuts on a character boundary', () => {
        const cut = savedReaderChapter({ chapter: '😀'.repeat(300) });
        expect(Array.from(cut)).toHaveLength(READER_PLACE_CHAPTER_MAX);
    });
});

describe('readerPlaceDetail', () => {
    test('PDF single page with and without a count', () => {
        expect(readerPlaceDetail('pdf', { page: 3, page_count: 6 })).toBe('page 3 of 6');
        expect(readerPlaceDetail('pdf', { page: 3, page_count: 6 }, { sentenceStart: true })).toBe(
            'Page 3 of 6',
        );
        expect(readerPlaceDetail('pdf', { page: 3 })).toBe('page 3');
        expect(readerPlaceDetail('pdf', { page: 3 }, { sentenceStart: true })).toBe('Page 3');
    });

    test('PDF printed labels sit beside the physical page when they differ', () => {
        expect(readerPlaceDetail('pdf', { page: 12, page_count: 40, page_label: 'x' })).toBe(
            'page 12 (x) of 40',
        );
        expect(
            readerPlaceDetail(
                'pdf',
                { page: 12, page_count: 40, page_label: 'x' },
                {
                    sentenceStart: true,
                },
            ),
        ).toBe('Page 12 (x) of 40');
        expect(readerPlaceDetail('pdf', { page: 12, page_label: 'x' })).toBe('page 12 (x)');
        expect(readerPlaceDetail('pdf', { page: 12, page_count: 40, page_label: '12' })).toBe(
            'page 12 of 40',
        );
    });

    test('PDF spread uses the first and last visible page', () => {
        const locator = { page: 4, page_count: 10, visible_pages: [4, 5] };
        expect(readerPlaceDetail('pdf', locator)).toBe('pages 4–5 of 10');
        expect(readerPlaceDetail('pdf', locator, { sentenceStart: true })).toBe('Pages 4–5 of 10');
    });

    test('EPUB displayed pages', () => {
        expect(readerPlaceDetail('epub', { displayed: { page: 2, total: 9 } })).toBe('page 2 of 9');
        expect(
            readerPlaceDetail(
                'epub',
                { displayed: { page: 2, total: 9 } },
                { sentenceStart: true },
            ),
        ).toBe('Page 2 of 9');
    });

    test('nothing usable gives an empty string, never a percentage', () => {
        expect(readerPlaceDetail('pdf', { progress_percent: 40 })).toBe('');
        expect(readerPlaceDetail('epub', { displayed: { page: 0, total: 9 } })).toBe('');
        expect(readerPlaceDetail('epub', null)).toBe('');
    });
});

describe('withReaderPlaceChapter', () => {
    test('copies with the normalised chapter', () => {
        const locator = { page: 2 };
        const result = withReaderPlaceChapter(locator, '  Intro \n one ');
        expect(result).toEqual({ page: 2, chapter: 'Intro one' });
        expect(result).not.toBe(locator);
        expect(locator).toEqual({ page: 2 });
    });

    test('returns the same reference when nothing can be added', () => {
        const locator = { page: 2 };
        expect(withReaderPlaceChapter(locator, '   ')).toBe(locator);
        expect(withReaderPlaceChapter('opaque', 'Intro')).toBe('opaque');
    });
});

describe('readerContentEntryFor', () => {
    test('PDF returns the entry itself, the deepest one at or before the page winning ties', () => {
        const deep = entry('Deep', pdf(5));
        const outline = [entry('A', pdf(1), [entry('A1', pdf(5), [deep])]), entry('B', pdf(9))];
        expect(readerContentEntryFor('pdf', pdf(7), outline)).toBe(deep);
        expect(readerContentEntryFor('pdf', pdf(9), outline)?.label).toBe('B');
        expect(readerContentEntryFor('pdf', pdf(1), outline)?.label).toBe('A');
    });

    test('EPUB returns the entry listed for the document, ignoring the fragment', () => {
        const two = entry('Two', epub('text/ch2.xhtml'));
        const contents = [entry('One', epub('text/ch1.xhtml')), two];
        expect(readerContentEntryFor('epub', epub('text/ch2.xhtml#p3'), contents)).toBe(two);
    });

    test('an unlisted EPUB document takes the nearest listed earlier one through the spine', () => {
        const two = entry('Two', epub('text/ch2.xhtml'));
        const contents = [
            entry('One', epub('text/ch1.xhtml')),
            two,
            entry('Four', epub('text/ch4.xhtml')),
        ];
        const spine = ['text/ch1.xhtml', 'text/ch2.xhtml', 'text/ch3.xhtml', 'text/ch4.xhtml'];
        expect(readerContentEntryFor('epub', epub('text/ch3.xhtml'), contents, spine)).toBe(two);
    });

    test('one file with several chapters: the anchor picks the chapter, its sections stay under it', () => {
        const one = entry('Chapter 1', epub('book.xhtml#ch1'), [
            entry('1.1', epub('book.xhtml#s11')),
        ]);
        const two = entry('Chapter 2', epub('book.xhtml#ch2'));
        const contents = [one, two];
        expect(
            readerContentEntryFor('epub', { href: 'book.xhtml', toc_fragment: 'ch2' }, contents),
        ).toBe(two);
        expect(
            readerContentEntryFor('epub', { href: 'book.xhtml', toc_fragment: 's11' }, contents),
        ).toBe(one);
        expect(
            readerChapterFor('epub', { href: 'book.xhtml', toc_fragment: 'ch2' }, contents),
        ).toBe('Chapter 2');
    });

    test('one file with several chapters and no anchor names none rather than the first', () => {
        const contents = [
            entry('Chapter 1', epub('book.xhtml#ch1')),
            entry('Chapter 2', epub('book.xhtml#ch2')),
        ];
        expect(readerContentEntryFor('epub', epub('book.xhtml'), contents)).toBeUndefined();
        expect(
            readerContentEntryFor('epub', { href: 'book.xhtml', toc_fragment: 'gone' }, contents),
        ).toBeUndefined();
        expect(readerChapterFor('epub', epub('book.xhtml'), contents)).toBe('');
    });

    test('returns undefined when nothing matches', () => {
        const contents = [entry('Two', epub('text/ch2.xhtml'))];
        // Unlisted and no spine, not in the spine, or before every listed document.
        expect(readerContentEntryFor('epub', epub('text/ch3.xhtml'), contents)).toBeUndefined();
        expect(
            readerContentEntryFor('epub', epub('text/ch9.xhtml'), contents, ['text/ch2.xhtml']),
        ).toBeUndefined();
        expect(
            readerContentEntryFor('epub', epub('text/ch1.xhtml'), contents, [
                'text/ch1.xhtml',
                'text/ch2.xhtml',
            ]),
        ).toBeUndefined();
        expect(readerContentEntryFor('epub', {}, contents)).toBeUndefined();
        expect(readerContentEntryFor('pdf', pdf(1), [entry('Late', pdf(4))])).toBeUndefined();
        expect(readerContentEntryFor('pdf', {}, [entry('A', pdf(1))])).toBeUndefined();
    });
});
