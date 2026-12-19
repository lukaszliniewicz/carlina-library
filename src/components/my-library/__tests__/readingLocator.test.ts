import { expect, test } from '@jest/globals';
import {
    getReaderLocatorLocationLabel,
    getReadingProgressLocationLabel,
    getReadingAnnotationLocationSortKey,
} from '../readingLocator';

test.each([
    [{ page: 2, page_number: 9 }, 'Page 2'],
    [{ page_number: '3' }, 'Page 3'],
    [{ pageNumber: 4 }, 'Page 4'],
    [{ progress_percent: 21.2 }, '21%'],
    [{ percentage: '38' }, '38%'],
    [{ progress: 50 }, '50%'],
    [{ page: {}, page_number: 8, progress: 25 }, '25%'],
])('preserves known scalar fields and active-key precedence: %j', (locator, label) => {
    expect(getReaderLocatorLocationLabel(locator, 'pdf')).toBe(label);
});

test.each([
    null,
    [],
    4,
    false,
    'opaque text',
    { page: true },
    { page: [3] },
    { page: { valueOf: 0, toString: 0 } },
    { progress: { valueOf: 0, toString: 0 } },
    { page: 'Infinity', progress: 'NaN' },
])('unsupported opaque shapes keep the existing fallback without coercion: %j', (locator) => {
    expect(getReaderLocatorLocationLabel(locator, 'epub')).toBe('EPUB');
    expect(getReaderLocatorLocationLabel(locator)).toBe('Saved location');
});

test('location ordering retains server keys, canonical scalars, CFI and identity fallbacks', () => {
    const key = (locator: unknown, sortKey?: string) =>
        getReadingAnnotationLocationSortKey({
            id: 7,
            locator,
            ...(sortKey === undefined ? {} : { sort_key: sortKey }),
        });
    expect(key({ page: { valueOf: 0, toString: 0 } }, 'server-key')).toBe('server-key');
    expect(key({ page: '3' })).toBe('pdf:00000003');
    expect(key({ progress: 0 })).toBe('progress:00000000');
    expect(key({ percentage: '25.5' })).toBe('progress:00002550');
    for (const cfiKey of ['cfi', 'epub_cfi', 'epubCfi'])
        expect(key({ [cfiKey]: 'epubcfi(/6/2)' })).toBe('epub:epubcfi(/6/2)');
    expect(key({ page: { valueOf: 0, toString: 0 }, cfi: {} })).toBe('z:7');
});

test('secondary progress labels add a page or format without repeating the percentage', () => {
    expect(
        getReadingProgressLocationLabel({
            locator: { progress_percent: 21 },
            progress_percent: 21,
            format: 'epub',
        }),
    ).toBe('');
    expect(
        getReadingProgressLocationLabel({
            locator: { page: 11 },
            progress_percent: 21,
            format: 'pdf',
        }),
    ).toBe('Page 11');
    expect(
        getReadingProgressLocationLabel({ locator: false, progress_percent: 21, format: 'epub' }),
    ).toBe('EPUB');
    // An item-only row has no format and no position: the generic fallback
    // would hide the stored percentage from every caller.
    expect(getReadingProgressLocationLabel({ locator: {}, progress_percent: 42, format: '' })).toBe(
        '',
    );
});
