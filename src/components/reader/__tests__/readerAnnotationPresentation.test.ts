import { describe, expect, test } from '@jest/globals';
import type { ReaderAnnotation } from '../readerAnnotations';
import { getBookmarkSortValue, sortBookmarks } from '../readerAnnotationPresentation';

const annotation = (id: number, locator: unknown): ReaderAnnotation => ({
    id,
    user_id: 17,
    item_id: 41,
    version_id: 8,
    format: 'epub',
    annotation_type: 'bookmark',
    locator,
    created_at: '2026-12-18T00:00:00Z',
    updated_at: '2026-12-18T00:00:00Z',
});

describe('bookmark ordering', () => {
    test('a 0 progress is a place at the start, not a missing location', () => {
        expect(getBookmarkSortValue(annotation(4, { progress_percent: 0 }))).toBe(10000);
        // The first alias that is a finite number wins, even when it is 0.
        expect(getBookmarkSortValue(annotation(4, { progress_percent: 0, percentage: 20 }))).toBe(
            10000,
        );
        expect(getBookmarkSortValue(annotation(4, { percentage: 20 }))).toBe(10020);
        // A non-numeric alias is skipped rather than poisoning the chain.
        expect(getBookmarkSortValue(annotation(4, { progress_percent: 'n/a', progress: 5 }))).toBe(
            10005,
        );
        expect(getBookmarkSortValue(annotation(4, { progress: '12.5' }))).toBe(10012.5);
        expect(getBookmarkSortValue(annotation(4, {}))).toBe(20004);
    });

    test('start-of-book annotations sort before later ones and unplaced ones', () => {
        const sorted = sortBookmarks([
            annotation(9, { progress_percent: 50 }),
            annotation(3, { progress_percent: 0 }),
            annotation(2, {}),
        ]);
        expect(sorted.map((bookmark) => bookmark.id)).toEqual([3, 9, 2]);
    });
});
