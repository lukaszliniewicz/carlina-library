import { describe, expect, test } from '@jest/globals';
import {
    getEpubCfiFromLocator,
    getEpubHrefFromLocator,
    getLocatorKey,
    getPdfPageFromLocator,
    getPdfPageLabelFromLocator,
} from '../locatorUtils';
import { readerSharePath } from '../readerShareLinks';

const cfi = 'epubcfi(/6/2!/4/2:7)';
const href = 'text/chapter.xhtml#section';

describe('consumed reader locations', () => {
    test('valid opaque JSON cannot trigger object coercion or become an EPUB destination', () => {
        const locator: unknown = JSON.parse(
            '{"page":{"toString":null},"cfi":{"opaque":true},"href":["chapter.xhtml"]}',
        );
        const original = JSON.stringify(locator);
        expect(getPdfPageFromLocator(locator)).toBe(0);
        expect(getEpubCfiFromLocator(locator)).toBe('');
        expect(getEpubHrefFromLocator(locator)).toBe('');
        expect(getLocatorKey(locator)).toBe(original);
        expect(readerSharePath(9, locator)).toBe('reader/9');
        expect(JSON.stringify(locator)).toBe(original);
    });

    test('reads only a trimmed string printed page label', () => {
        expect(getPdfPageLabelFromLocator({ page_label: ' xii ' })).toBe('xii');
        expect(getPdfPageLabelFromLocator({ page_label: 12 })).toBe('');
        expect(getPdfPageLabelFromLocator(null)).toBe('');
    });

    test('keeps numeric page aliases usable for restoration, matching and sharing', () => {
        for (const locator of [{ page: 12 }, { page_number: '12' }, { pageNumber: ' 12 ' }]) {
            expect(getPdfPageFromLocator(locator)).toBe(12);
            expect(getLocatorKey(locator)).toBe('pdf:12');
            expect(readerSharePath(9, locator)).toBe('reader/9?reader_page=12');
        }
    });

    test('uses only positive safe integral page values', () => {
        for (const page of [
            true,
            [],
            {},
            { toString: null },
            '',
            ' ',
            'bad',
            -1,
            0,
            1.5,
            Infinity,
            NaN,
            Number.MAX_SAFE_INTEGER + 1,
        ]) {
            expect(getPdfPageFromLocator({ page })).toBe(0);
        }
    });

    test('preserves EPUB CFI and href aliases without changing the saved payload', () => {
        for (const locator of [{ cfi }, { epub_cfi: cfi }, { epubCfi: cfi }]) {
            expect(getEpubCfiFromLocator(locator)).toBe(cfi);
            expect(getLocatorKey(locator)).toBe(`epub:${cfi}`);
            expect(readerSharePath(9, locator)).toBe(
                'reader/9?cfi=epubcfi%28%2F6%2F2%21%2F4%2F2%3A7%29',
            );
        }
        for (const locator of [{ href }, { epub_href: href }, { epubHref: href }]) {
            expect(getEpubHrefFromLocator(locator)).toBe(href);
            expect(getLocatorKey(locator)).toBe(`epub:${href}`);
            expect(readerSharePath(9, locator)).toBe(
                `reader/9?reader_href=${encodeURIComponent(href)}`,
            );
        }
    });

    test('keeps first-truthy alias precedence rather than guessing around malformed preferred data', () => {
        expect(getPdfPageFromLocator({ page: 3, page_number: 4, pageNumber: 5 })).toBe(3);
        expect(getPdfPageFromLocator({ page: '', page_number: '4' })).toBe(4);
        expect(getPdfPageFromLocator({ page: {}, page_number: 4 })).toBe(0);
        expect(getEpubCfiFromLocator({ cfi, epub_cfi: 'other' })).toBe(cfi);
        expect(getEpubCfiFromLocator({ cfi: [], epub_cfi: cfi })).toBe('');
        expect(getEpubHrefFromLocator({ href, epubHref: 'other.xhtml' })).toBe(href);
        expect(getEpubHrefFromLocator({ href: true, epubHref: href })).toBe('');
        expect(getLocatorKey({ cfi, href, page: 3 })).toBe(`epub:${cfi}`);
        expect(getLocatorKey({ href, page: 3 })).toBe(`epub:${href}`);
    });

    test('preserves unknown objects and arrays as opaque keys without inventing a location', () => {
        for (const locator of [
            { future: { marker: true } },
            [1, { page: 2 }],
            { page: { opaque: true } },
        ]) {
            const original = JSON.stringify(locator);
            expect(getPdfPageFromLocator(locator)).toBe(0);
            expect(getEpubCfiFromLocator(locator)).toBe('');
            expect(getEpubHrefFromLocator(locator)).toBe('');
            expect(getLocatorKey(locator)).toBe(original);
            expect(JSON.stringify(locator)).toBe(original);
        }
    });

    test('opaque scalar roots remain unusable as navigation without being rewritten', () => {
        for (const locator of [null, false, 0, 8, 'opaque text', undefined]) {
            expect(getPdfPageFromLocator(locator)).toBe(0);
            expect(getEpubCfiFromLocator(locator)).toBe('');
            expect(getEpubHrefFromLocator(locator)).toBe('');
            expect(getLocatorKey(locator)).toBe('');
        }
    });

    test('non-JSON values retain the existing serialization failure fallback', () => {
        const cycle: { self?: unknown } = {};
        cycle.self = cycle;
        expect(getLocatorKey(cycle)).toBe('');
        expect(getLocatorKey({ toJSON: () => undefined })).toBe('');
    });
});
