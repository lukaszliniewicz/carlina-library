import { expect, test } from '@jest/globals';
import { itemFixture } from '../itemTestFixture';
import { ReadingAnnotation, ReadingProgress } from '../workspaceRecords';
import { selectCurrentReads } from '../readingSelectors';
import { selectSavedBooks, summarizeSavedBooks } from '../savedBookSelectors';

const progress = (id: number, itemId: number, time: string, percent = 50): ReadingProgress => ({
    id,
    item_id: itemId,
    version_id: id + 100,
    format: 'pdf',
    locator: null,
    progress_percent: percent,
    last_read_at: time,
    created_at: time,
    updated_at: time,
});
const annotation = (
    id: number,
    itemId: number,
    time: string,
    type: ReadingAnnotation['annotation_type'] = 'note',
): ReadingAnnotation => ({
    id,
    item_id: itemId,
    version_id: id + 100,
    format: 'pdf',
    locator: null,
    annotation_type: type,
    created_at: time,
    updated_at: time,
});
const old = '2020-01-01 12:00:00';
const recent = '2026-10-16 12:00:00';

test('summaries use the latest saved-item progress and count only its reader records', () => {
    const items = [itemFixture({ id: 1 }), itemFixture({ id: 2 })];
    const progresses = [
        progress(1, 1, recent),
        progress(2, 1, old),
        progress(3, 8, recent),
        progress(4, 1, recent, 60),
    ];
    const annotations = [
        annotation(1, 1, old),
        annotation(2, 1, recent, 'highlight'),
        annotation(3, 8, recent),
    ];
    const before = JSON.stringify([items, progresses, annotations]);
    const summaries = summarizeSavedBooks(items, annotations, progresses);
    expect(summaries.get(1)).toEqual({
        progress: progresses[3],
        annotationCount: 2,
        annotationCounts: { bookmark: 0, highlight: 1, note: 1, citation: 0 },
        lastAnnotationAt: recent,
    });
    expect(summaries.get(2)?.progress).toBeNull();
    expect(summaries.has(8)).toBe(false);
    expect(JSON.stringify([items, progresses, annotations])).toBe(before);
});

test('canonical nested identity and zero-orphan fallback retain the existing association', () => {
    const record = { ...progress(1, 0, recent), item: { id: 2, title: '', slug: '' } };
    const note = { ...annotation(1, 2, recent), item: { id: 0, title: '', slug: '' } };
    const summaries = summarizeSavedBooks([itemFixture({ id: 2 })], [note], [record]);
    expect(summaries.get(2)?.progress).toBe(record);
    expect(summaries.get(2)?.annotationCount).toBe(1);
});

test('search includes catalogue metadata and annotation text while status counts overlap', () => {
    const items = [
        itemFixture({ id: 1, title: 'First', item_author: 'Scholar' }),
        itemFixture({ id: 2, title: 'Second' }),
        itemFixture({ id: 3, title: 'Third' }),
    ];
    const summaries = summarizeSavedBooks(
        items,
        [annotation(1, 1, recent), annotation(2, 3, recent)],
        [progress(1, 1, recent)],
    );
    const text = new Map([[2, 'SCHOLAR annotation search text']]);
    const result = selectSavedBooks(items, summaries, text, ' scholar ', 'not-started', 'recent');
    expect(result.counts).toEqual({ all: 2, 'in-progress': 1, annotated: 1, 'not-started': 1 });
    expect(result.items.map(({ id }) => id)).toEqual([2]);
    expect(
        selectSavedBooks(items, summaries, text, '', 'annotated', 'title').items.map(
            ({ id }) => id,
        ),
    ).toEqual([1, 3]);
});

test('title, progress and note-count order use stable canonical activity tie breaks', () => {
    const items = [
        itemFixture({ id: 1, title: 'Beta', date_modified: old }),
        itemFixture({ id: 2, title: 'Alpha', date_modified: old }),
        itemFixture({ id: 3, title: 'Gamma', date_modified: recent }),
        itemFixture({ id: 4, title: 'Gamma', date_modified: recent }),
    ];
    const summaries = summarizeSavedBooks(
        items,
        [annotation(1, 1, old), annotation(2, 1, old), annotation(3, 2, old)],
        [progress(1, 1, old, 25), progress(2, 2, old, 80)],
    );
    const before = JSON.stringify(items);
    const order = (sort: 'title' | 'progress' | 'saved' | 'recent') =>
        selectSavedBooks(items, summaries, new Map(), '', 'all', sort).items.map(({ id }) => id);
    expect(order('title')).toEqual([2, 1, 3, 4]);
    expect(order('progress')).toEqual([2, 1, 3, 4]);
    expect(order('saved')).toEqual([1, 2, 3, 4]);
    expect(order('recent')).toEqual([3, 4, 1, 2]);
    expect(JSON.stringify(items)).toBe(before);
});

test('reading activity outranks catalogue dates and missing/invalid dates remain stable', () => {
    const items = [
        itemFixture({ id: 1, date_modified: null, date_created: null }),
        itemFixture({ id: 2, date_modified: 'invalid', date_created: old }),
        itemFixture({ id: 3, date_modified: old }),
    ];
    const summaries = summarizeSavedBooks(items, [], [progress(1, 3, recent)]);
    expect(
        selectSavedBooks(items, summaries, new Map(), '', 'all', 'recent').items.map(
            ({ id }) => id,
        ),
    ).toEqual([3, 1, 2]);
});

test('In progress and Not started count a book with saved items as started', () => {
    const items = [
        itemFixture({ id: 1, title: 'Progress only' }),
        itemFixture({ id: 2, title: 'Notes only' }),
        itemFixture({ id: 3, title: 'Neither' }),
    ];
    const annotations = [annotation(1, 2, recent, 'highlight'), annotation(2, 2, old, 'bookmark')];
    const summaries = summarizeSavedBooks(
        items,
        annotations,
        selectCurrentReads([progress(1, 1, recent)], annotations),
    );
    const ids = (status: 'in-progress' | 'not-started' | 'annotated') =>
        selectSavedBooks(items, summaries, new Map(), '', status, 'title').items.map(
            ({ id }) => id,
        );
    expect(ids('in-progress')).toEqual([2, 1]);
    expect(ids('not-started')).toEqual([3]);
    expect(ids('annotated')).toEqual([2]);
    expect(summaries.get(2)?.progress?.savedStart?.id).toBe(1);
    expect(selectSavedBooks(items, summaries, new Map(), '', 'all', 'title').counts).toEqual({
        all: 3,
        'in-progress': 2,
        annotated: 1,
        'not-started': 1,
    });
});
