import { afterEach, expect, test } from '@jest/globals';
import { resetLocaleData, setLocaleData } from '@wordpress/i18n';
import {
    getReadingAnnotationCountLabel,
    getReadingAnnotationDisplayTypeLabel,
    getReadingAnnotationLocationLabel,
    getReadingInProgressCountLabel,
} from '../readingLabels';
import { readingAnnotationFixture } from '../readingTestFixture';

afterEach(() => resetLocaleData(undefined, 'free-library'));

test.each([
    ['highlight', 1, '1 highlight'],
    ['highlight', 3, '3 highlights'],
    ['note', 1, '1 note'],
    ['note', 2, '2 notes'],
    ['citation', 1, '1 citation'],
    ['citation', 4, '4 citations'],
    ['bookmark', 1, '1 bookmark'],
    ['bookmark', 0, '0 bookmarks'],
] as const)('%s count %d reads "%s"', (type, count, expected) => {
    expect(getReadingAnnotationCountLabel(type, count)).toBe(expected);
});

test('the highlight count uses the reader context and every plural form of the catalogue', () => {
    setLocaleData(
        {
            '': {
                domain: 'free-library',
                lang: 'pl_PL',
                plural_forms:
                    'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);',
            },
            'marked passages in the reader\u0004%d highlight': [
                '%d zakreślenie',
                '%d zakreślenia',
                '%d zakreśleń',
            ],
            '%d highlight': ['wrong: no context'],
        },
        'free-library',
    );
    expect(getReadingAnnotationCountLabel('highlight', 1)).toBe('1 zakreślenie');
    expect(getReadingAnnotationCountLabel('highlight', 22)).toBe('22 zakreślenia');
    expect(getReadingAnnotationCountLabel('highlight', 5)).toBe('5 zakreśleń');
});

test('the in-progress count uses every plural form of the catalogue', () => {
    expect(getReadingInProgressCountLabel(1)).toBe('1 in progress');
    setLocaleData(
        {
            '': {
                domain: 'free-library',
                lang: 'pl_PL',
                plural_forms:
                    'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);',
            },
            '%d in progress': ['%d czytana', '%d czytane', '%d czytanych'],
        },
        'free-library',
    );
    expect(getReadingInProgressCountLabel(22)).toBe('22 czytane');
});

test('a highlight with note text is badged as a note, in sentence case', () => {
    const label = (overrides: Parameters<typeof readingAnnotationFixture>[0]) =>
        getReadingAnnotationDisplayTypeLabel(readingAnnotationFixture(overrides));
    expect(label({ annotation_type: 'highlight', selected_text: 'Marked', note: 'Mine' })).toBe(
        'Note',
    );
    expect(label({ annotation_type: 'highlight', selected_text: 'Marked' })).toBe('Highlight');
    expect(label({ annotation_type: 'note' })).toBe('Note');
    expect(label({ annotation_type: 'bookmark' })).toBe('Bookmark');
    expect(label({ annotation_type: 'citation', citation_text: 'Cited' })).toBe('Citation');
});

test.each([
    [
        { chapter: 'Part I', displayed: { page: 12, total: 240 }, progress: 31 },
        'epub',
        'Part I \u00b7 page 12 of 240',
    ],
    [{ chapter: 'Part I', page: 4 }, 'pdf', 'Part I \u00b7 page 4'],
    [{ page: 4 }, 'pdf', 'Page 4'],
    [{ displayed: { page: 2, total: 9 } }, 'epub', 'Page 2 of 9'],
    [{ chapter: 'Part I', progress: 31 }, 'epub', 'Part I'],
    [{ progress: 31 }, 'epub', ''],
    [null, 'pdf', ''],
] as const)('the place of a saved item is never a percentage: %j', (locator, format, label) => {
    expect(
        getReadingAnnotationLocationLabel({
            id: 1,
            version_id: 2,
            format,
            annotation_type: 'note',
            locator,
            created_at: '',
            updated_at: '',
        }),
    ).toBe(label);
});
