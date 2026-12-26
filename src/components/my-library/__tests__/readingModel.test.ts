import { expect, test } from '@jest/globals';
import {
    clampReadingPercent,
    formatReadingAnnotationDate,
    getReadingAnnotationReaderPath,
    getReadingAnnotationSearchText,
    getReadingAnnotationTags,
    getReadingDate,
    getReadingItemId,
    getReadingProgressReaderPath,
    getReadingProgressSearchText,
    getReadingResourceKey,
    normalizeReadingTag,
    parseReadingAnnotationTagsInput,
} from '../readingModel';
import {
    readingAnnotationFixture as note,
    readingProgressFixture as progress,
} from '../readingTestFixture';

test('tag display preserves the first spelling, normalizes whitespace and leaves stored content untouched', () => {
    const row = note({ tags: ['##Science', 'science', 'two   words', '', '#', 'two words'] });
    const before = JSON.stringify(row);
    expect(getReadingAnnotationTags(row)).toEqual(['Science', 'two words']);
    expect(getReadingAnnotationTags(note())).toEqual([]);
    expect(normalizeReadingTag(null)).toBe('');
    expect(JSON.stringify(row)).toBe(before);
});

test('edited tags retain the existing post-truncation uniqueness and twenty-tag limit', () => {
    const long = 'a'.repeat(40);
    expect(parseReadingAnnotationTagsInput(`##Alpha; alpha\nBeta,${long}x,${long}y`)).toEqual([
        'Alpha',
        'Beta',
        long,
    ]);
    expect(
        parseReadingAnnotationTagsInput(Array.from({ length: 25 }, (_, i) => `tag${i}`).join(',')),
    ).toEqual(Array.from({ length: 20 }, (_, i) => `tag${i}`));
});

test('resource identity prefers the native item, retains version-only orphans and never fabricates a reader-zero path', () => {
    const itemOnly = note({ version_id: 0, format: '' });
    expect(getReadingItemId(itemOnly)).toBe(1);
    expect(getReadingResourceKey(itemOnly)).toBe('item:1');
    expect(getReadingAnnotationReaderPath(itemOnly)).toBe('/item/synthetic-resource');
    expect(getReadingProgressReaderPath(progress({ version_id: 0 }))).toBe(
        '/item/synthetic-resource',
    );
    const orphan = note({ item_id: 0, item: { id: 0, title: '', slug: '' } });
    expect(getReadingItemId(orphan)).toBe(0);
    expect(getReadingResourceKey(orphan)).toBe('version:101');
    expect(getReadingAnnotationReaderPath(orphan)).toBe('/reader/101?annotation=1');
    expect(getReadingResourceKey({ ...orphan, version_id: 0 })).toBe('');
    expect(getReadingAnnotationReaderPath({ ...orphan, version_id: 0 })).toBe('');
    expect(
        getReadingProgressReaderPath(
            progress({ version_id: 0, item: { id: 0, title: '', slug: '' } }),
        ),
    ).toBe('');
});

test('search retains textual reading fields and safe labels without exposing opaque locator objects', () => {
    const row = note({
        selected_text: 'Selected passage',
        note: 'Personal note',
        citation_text: 'Reference',
        tags: ['##History'],
    });
    expect(getReadingAnnotationSearchText(row)).toBe(
        'Synthetic resource note Selected passage Personal note Reference History',
    );
    expect(
        getReadingProgressSearchText(
            progress({ version: { id: 101, variant_label: 'Edition A' } }),
        ),
    ).toBe('Synthetic resource pdf Page 3 Edition A');
    expect(
        getReadingAnnotationSearchText(note({ locator: { page: { toString: 0, valueOf: 0 } } })),
    ).toBe('Synthetic resource note');
});

test('date and percentage presentation preserve valid values and finite fallbacks', () => {
    expect(getReadingDate('invalid')).toBeNull();
    expect(getReadingDate('0000-00-00 00:00:00')).toBeNull();
    expect(formatReadingAnnotationDate()).toBe('');
    const date = new Date('2026-10-16T10:00:00');
    const locale = window.freeLibrarySettings?.locale || navigator.language || 'en-US';
    expect(formatReadingAnnotationDate('2026-10-16 10:00:00')).toBe(
        new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric' }).format(date),
    );
    expect([-1, 50, 101, Infinity, NaN].map(clampReadingPercent)).toEqual([0, 50, 100, 0, 0]);
});

test('Continue reads on from progress, or opens at the place of the saved item a book started from', () => {
    expect(getReadingProgressReaderPath(progress())).toBe('/reader/101');
    expect(getReadingProgressReaderPath(progress({ format: 'audio' }))).toBe('/listen/101');
    const epub = note({
        format: 'epub',
        version_id: 202,
        locator: { format: 'epub', cfi: 'epubcfi(/6/4!/4/304,/1:0,/1:20)' },
    });
    const epubPath = getReadingProgressReaderPath({
        ...progress({ version_id: 202, locator: epub.locator }),
        savedStart: epub,
    });
    expect(epubPath.startsWith('/reader/202?')).toBe(true);
    expect(new URLSearchParams(epubPath.split('?')[1]).get('cfi')).toBe(
        'epubcfi(/6/4!/4/304,/1:0,/1:20)',
    );
    // The reader's own saved place, once read, wins over the note's place.
    expect(new URLSearchParams(epubPath.split('?')[1]).get('resume')).toBe('1');
    const pdf = note({ locator: { page: 9 } });
    expect(
        getReadingProgressReaderPath({ ...progress({ locator: pdf.locator }), savedStart: pdf }),
    ).toBe('/reader/101?reader_page=9&resume=1');
    const placeless = note({ locator: {} });
    expect(
        getReadingProgressReaderPath({ ...progress({ locator: {} }), savedStart: placeless }),
    ).toBe('/reader/101');
    expect(getReadingProgressReaderPath({ ...progress({ version_id: 0 }), savedStart: pdf })).toBe(
        '/item/synthetic-resource',
    );
});
