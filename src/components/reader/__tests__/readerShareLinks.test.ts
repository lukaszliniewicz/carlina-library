import { describe, expect, test } from '@jest/globals';
import {
    isReaderTocId,
    readerAddressStart,
    readerSharePath,
    readerStartLocator,
    makeReaderShareTarget,
    readerSharePagePath,
    readerShareMessage,
    readerShareLocationLabel,
} from '../readerShareLinks';
import type { ReaderContentEntry } from '../readerNavigationTypes';

describe('reader sharing section titles', () => {
    const entry = (
        id: string,
        label: string,
        href: string,
        children: ReaderContentEntry[] = [],
    ): ReaderContentEntry => ({ id, label, locator: { format: 'epub', href }, children });
    const chapter = entry('chapter', 'A short history', 'text/chapter.xhtml', [
        entry('heading', 'The early years', 'text/chapter.xhtml#early'),
    ]);

    test('uses a known chapter or exact nested heading title while retaining the precise link', () => {
        for (const [href, label] of [
            ['text/chapter.xhtml', 'A short history'],
            ['./text/chapter.xhtml#early', 'The early years'],
        ]) {
            const locator = { href, cfi: 'epubcfi(/6/2!/4/2:1)' };
            const target = makeReaderShareTarget(
                4,
                locator,
                readerShareLocationLabel(locator, [chapter], 'Section 2 of 30'),
                { format: 'epub' },
            );
            expect(target.label).toBe(label);
            expect(target.path).toBe(readerSharePath(4, locator));
            expect(readerShareMessage('A book', target.label, target.path)).toContain(
                `A book: ${label}`,
            );
        }
    });
    test('uses a unique published section title even when its target includes an anchor', () => {
        expect(
            readerShareLocationLabel(
                { href: 'text/chapter.xhtml' },
                [entry('chapter', 'A short history', 'text/chapter.xhtml#start')],
                'Section 2 of 30',
            ),
        ).toBe('A short history');
    });
    test('keeps the existing location label when the source does not identify a unique section', () => {
        const ambiguous = [
            entry('a', 'First', 'chapter.xhtml#a'),
            entry('b', 'Second', 'chapter.xhtml#b'),
        ];
        for (const locator of [
            { href: 'chapter.xhtml' },
            { href: 'missing.xhtml' },
            { page: 2 },
            {},
        ]) {
            expect(readerShareLocationLabel(locator, ambiguous, 'Current location')).toBe(
                'Current location',
            );
        }
    });
});

describe('reader sharing locations', () => {
    test('opens an EPUB package href while refusing remote or executable targets', () => {
        const href = 'OEBPS/chapters/chapter2.xhtml?mode=reading#section3';
        const path = readerSharePath(4, { href });
        expect(readerStartLocator(new URLSearchParams(path.split('?')[1]), 'epub')).toEqual({
            format: 'epub',
            href,
        });
        for (const unsafe of [
            'https://outside.example/book',
            '//outside.example/book',
            'javascript:bad',
            '%2F%2Foutside.example',
            'chapter\\bad.xhtml',
            'chapter\n.xhtml',
            '#section',
            '?mode=reading',
            '%E0%A4%A',
        ]) {
            expect(
                readerStartLocator(new URLSearchParams({ reader_href: unsafe }), 'epub'),
            ).toBeNull();
        }
    });
    test('serializes only a page or CFI, never notes, asset URLs or private annotation IDs', () => {
        expect(
            readerSharePath(4, {
                page: 9,
                note: 'private',
                annotation_id: 43,
                asset_url: 'secret',
            }),
        ).toBe('reader/4?reader_page=9');
        const cfi = 'epubcfi(/6/2[rozdział]!/4/2/1:0)';
        const path = readerSharePath(8, { cfi, href: 'private-file' });
        expect(readerStartLocator(new URLSearchParams(path.split('?')[1]), 'epub')).toEqual({
            format: 'epub',
            cfi,
        });
    });
    test('TOC references are resolved against the receiving document contents', () => {
        expect(readerSharePath(4, { href: 'chapter.xhtml' }, 'epub-toc-0-2')).toBe(
            'reader/4?toc=epub-toc-0-2',
        );
        expect(isReaderTocId('https://outside.example')).toBe(false);
        expect(isReaderTocId('toc_' + 'a'.repeat(24))).toBe(true);
    });
    test('ignores invalid, excessive and mismatched start values', () => {
        for (const query of [
            'reader_page=-1',
            'reader_page=1.5',
            'reader_page=Infinity',
            'reader_page=999999999999',
            'cfi=https://evil.example',
            'cfi=javascript:void(0)',
        ]) {
            expect(readerStartLocator(new URLSearchParams(query), 'pdf')).toBeNull();
            expect(readerStartLocator(new URLSearchParams(query), 'epub')).toBeNull();
        }
        expect(readerStartLocator(new URLSearchParams('reader_page=3'), 'pdf')).toEqual({
            format: 'pdf',
            page: 3,
        });
    });

    test('Continue from a saved note gives way to the reader’s own saved place', () => {
        const shared = new URLSearchParams('reader_page=9');
        const resumed = new URLSearchParams('reader_page=9&resume=1');
        const saved = { id: 3, locator: { page: 40 } };
        const page9 = { format: 'pdf', page: 9 };
        // A shared place always opens there.
        expect(readerAddressStart(shared, 'pdf', { loading: true, progress: null })).toEqual(page9);
        expect(readerAddressStart(shared, 'pdf', { loading: false, progress: saved })).toEqual(
            page9,
        );
        // Continue gives way to the saved place once read; a PDF waits for it.
        expect(readerAddressStart(resumed, 'pdf', { loading: true, progress: null })).toBeNull();
        expect(readerAddressStart(resumed, 'pdf', { loading: false, progress: saved })).toBeNull();
        // An EPUB note placed by chapter alone opens there too.
        expect(
            readerAddressStart(
                new URLSearchParams('reader_href=chapter-2.xhtml&resume=1'),
                'epub',
                { loading: true, progress: null },
            ),
        ).toEqual({ format: 'epub', href: 'chapter-2.xhtml' });
        expect(readerAddressStart(resumed, 'pdf', { loading: false, progress: null })).toEqual(
            page9,
        );
        expect(
            readerAddressStart(new URLSearchParams('resume=1'), 'pdf', {
                loading: false,
                progress: null,
            }),
        ).toBeNull();
    });
});

describe('explicit share payload boundary', () => {
    test('constructs a public location without serializing the private annotation object', () => {
        const target = makeReaderShareTarget(
            4,
            { page: 3, annotation_id: 7, note: 'secret', tags: ['private'] },
            'Page 3',
            { format: 'pdf', pageCount: 10, excerpt: 'Selected passage' },
        );
        expect(target.path).toBe('reader/4?reader_page=3');
        expect(target.note).toBe('');
        expect(JSON.stringify(target)).not.toMatch(/annotation_id|secret|tags/);
        expect(readerSharePagePath(target, '8')).toBe('reader/4?reader_page=8');
        for (const page of ['0', '11', '-1', '2.1', '1e2', 'Infinity', ''])
            expect(readerSharePagePath(target, page)).toBeNull();
    });
    test('rebuilds a PDF page instead of forwarding private URL fields', () => {
        expect(
            readerSharePagePath(
                { path: 'reader/4?annotation=7&_wpnonce=secret', label: 'Page 3', pageCount: 10 },
                '2',
            ),
        ).toBe('reader/4?reader_page=2');
        expect(
            readerSharePagePath({ path: 'https://outside.example/reader/4', label: '' }, '2'),
        ).toBeNull();
    });
    test('retains a valid TOC destination only while the selected page is unchanged', () => {
        for (const tocId of ['toc_' + 'a'.repeat(24), 'pdf-outline-0-2']) {
            const target = makeReaderShareTarget(4, { page: 3 }, 'Chapter', {
                format: 'pdf',
                pageCount: 10,
                tocId,
            });
            expect(readerSharePagePath(target, '3')).toBe(`reader/4?toc=${tocId}`);
            expect(readerSharePagePath(target, '8')).toBe('reader/4?reader_page=8');
            expect(
                readerSharePagePath(
                    {
                        ...target,
                        path: target.path + '&annotation=7&_wpnonce=private#share_token=private',
                    },
                    '3',
                ),
            ).toBe(`reader/4?toc=${tocId}`);
        }
        const target = {
            path: 'reader/4?toc=invalid&annotation=7',
            label: 'Chapter',
            page: 3,
            pageCount: 10,
        };
        expect(readerSharePagePath(target, '3')).toBe('reader/4?reader_page=3');
        expect(
            readerSharePagePath({ ...target, path: 'reader/4?toc=' + 'a'.repeat(300) }, '3'),
        ).toBe('reader/4?reader_page=3');
    });
    test('message content is separate from the reader link and includes only supplied parts', () => {
        expect(
            readerShareMessage('A book', 'Page 3', 'reader/4?reader_page=3', { excerpt: 'Words' }),
        ).toBe('A book: Page 3\n\n“Words”\n\nreader/4?reader_page=3');
        expect(readerShareMessage('A book', '', 'reader/4')).toBe('A book\n\nreader/4');
    });
});
