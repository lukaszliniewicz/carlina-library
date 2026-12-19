import { describe, expect, it } from '@jest/globals';
import {
    type HistoryEntries,
    MY_LIBRARY_ROUTE,
    previousEntryIs,
    readLibraryReturn,
    withLibraryReturn,
} from '../libraryReturn';

const site = 'https://library.example/library/reader/12?annotation=51';
const libraryHref = '/library/my-library';
const list = '/library/my-library?view=saved-reading&tag=uxtest&notes_sort=type&annotation=51';

describe('return_to round trip', () => {
    it('carries the whole list address in a reader link and reads it back as the same list', () => {
        const link = withLibraryReturn('/reader/12?annotation=51', list);
        const params = new URL(link, site).searchParams;
        expect(params.get('annotation')).toBe('51');
        expect(params.get('return_to')).toBe(list);
        expect(readLibraryReturn(params.get('return_to'), libraryHref, site)).toBe(
            `${MY_LIBRARY_ROUTE}?view=saved-reading&tag=uxtest&notes_sort=type&annotation=51`,
        );
    });

    it('replaces an earlier return address and leaves other links alone', () => {
        const link = withLibraryReturn('/reader/12?return_to=%2Fold', list);
        expect(new URL(link, site).searchParams.getAll('return_to')).toEqual([list]);
        expect(withLibraryReturn('/item/a-book', list)).toBe('/item/a-book');
        expect(withLibraryReturn('https://elsewhere.example/reader/12', list)).toBe(
            'https://elsewhere.example/reader/12',
        );
        expect(withLibraryReturn('/reader/12', '')).toBe('/reader/12');
    });

    it.each([
        [
            'an absolute address on this site',
            'https://library.example/library/my-library?view=reading',
        ],
        ['a trailing slash', '/library/my-library/?view=reading'],
    ])('accepts %s', (_case, value) => {
        expect(readLibraryReturn(value, libraryHref, site)).toBe('/my-library?view=reading');
    });

    it('keeps only the query, never a fragment', () => {
        expect(readLibraryReturn('/library/my-library?view=reading#top', libraryHref, site)).toBe(
            '/my-library?view=reading',
        );
        expect(readLibraryReturn('/library/my-library', libraryHref, site)).toBe('/my-library');
    });

    it.each([
        ['another site', 'https://evil.example/library/my-library?view=reading'],
        ['a protocol-relative address', '//evil.example/library/my-library'],
        ['a backslash host', '/\\evil.example/library/my-library'],
        ['another scheme on this host', 'http://library.example/library/my-library'],
        ['a script', 'javascript:alert(1)'],
        ['another page on this site', '/library/reader/12'],
        ['a path that only starts like My Library', '/library/my-library-old?view=reading'],
        ['a path that climbs out', '/library/my-library/../../wp-admin/'],
        ['the old marker', 'my-library'],
        ['an overlong value', `/library/my-library?q=${'a'.repeat(2100)}`],
        ['nothing', ''],
        ['no parameter', null],
    ])('refuses %s', (_case, value) => {
        expect(readLibraryReturn(value, libraryHref, site)).toBeNull();
    });
});

describe('Back after returning to the list', () => {
    const listUrl = new URL(list, site);
    const history = (urls: Array<string | null>, index: number): HistoryEntries => ({
        currentEntry: { index },
        entries: () => urls.map((url) => ({ url })),
    });

    it('goes back when the entry behind the reader is the same list', () => {
        expect(previousEntryIs(history([listUrl.href, site], 1), listUrl)).toBe(true);
    });

    it('treats the same filters in another order as the same list', () => {
        const reordered =
            'https://library.example/library/my-library/?annotation=51&notes_sort=type&tag=uxtest&view=saved-reading';
        expect(previousEntryIs(history([reordered, site], 1), listUrl)).toBe(true);
    });

    it.each([
        ['the browser has no Navigation API', undefined],
        ['the reader is the first entry', history([site], 0)],
        ['the list behind has other filters', history([`${listUrl.href}&q=other`, site], 1)],
        [
            'the entry behind is another page',
            history(['https://library.example/library/', site], 1),
        ],
        [
            'the entry behind is on another site',
            history(['https://evil.example/library/my-library', site], 1),
        ],
        ['the entry behind has no address', history([null, site], 1)],
    ])('adds an entry when %s', (_case, entries) => {
        expect(previousEntryIs(entries, listUrl)).toBe(false);
    });
});
