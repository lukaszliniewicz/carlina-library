import { expect, test } from '@jest/globals';
import {
    buildReadingAnnotationSearchIndex,
    buildReadingResourceOptions,
    getCurrentReadKey,
    groupReadingAnnotations,
    selectCurrentReads,
    selectReadingActivities,
    selectNavigableCurrentReads,
    selectReadingResource,
    sortSavedReadingAnnotations,
} from '../readingSelectors';
import { ReadingAnnotation } from '../workspaceRecords';
import {
    readingAnnotationFixture as note,
    readingProgressFixture as progress,
} from '../readingTestFixture';
import type { ReadingDateFilter } from '../workspaceModel';

const annotation = (
    id: number,
    title: string,
    page: number,
    type: ReadingAnnotation['annotation_type'],
    date: string,
): ReadingAnnotation => ({
    id,
    item_id: id,
    version_id: id + 100,
    format: 'pdf',
    locator: { page },
    annotation_type: type,
    created_at: date,
    updated_at: date,
    ...(title ? { item: { id, title, slug: 'synthetic-item' } } : {}),
});

test('recent, title/location and type ordering retain stable ties without mutating input', () => {
    const rows = [
        annotation(1, 'Beta', 2, 'note', '2020-01-01 10:00:00'),
        annotation(2, 'Alpha', 3, 'bookmark', '2026-10-16 10:00:00'),
        annotation(3, 'Alpha', 3, 'bookmark', '2026-10-16 10:00:00'),
    ];
    const before = JSON.stringify(rows);
    const ids = (option: 'recent' | 'resource' | 'location' | 'type') =>
        sortSavedReadingAnnotations(rows, option, 'Untitled resource').map(({ id }) => id);
    expect(ids('recent')).toEqual([2, 3, 1]);
    expect(ids('resource')).toEqual([2, 3, 1]);
    expect(ids('location')).toEqual([1, 2, 3]);
    expect(ids('type')).toEqual([2, 3, 1]);
    expect(JSON.stringify(rows)).toBe(before);
});

test('opaque locators, server order keys and missing item titles remain sortable', () => {
    const rows: ReadingAnnotation[] = [
        {
            ...annotation(1, '', 1, 'note', 'invalid'),
            locator: { page: { valueOf: 0, toString: 0 } },
        },
        annotation(2, 'Beta', 2, 'note', '0000-00-00 00:00:00'),
        {
            ...annotation(3, 'Alpha', 3, 'note', 'invalid'),
            locator: null,
            sort_key: 'pdf:00000001',
        },
    ];
    expect(
        sortSavedReadingAnnotations(rows, 'location', 'Untitled resource').map(({ id }) => id),
    ).toEqual([3, 2, 1]);
    expect(
        sortSavedReadingAnnotations(rows, 'resource', 'Untitled resource').map(({ id }) => id),
    ).toEqual([3, 2, 1]);
    expect(
        sortSavedReadingAnnotations(rows, 'recent', 'Untitled resource').map(({ id }) => id),
    ).toEqual([1, 2, 3]);
});

const filters = {
    collectionId: 'all',
    collectionItemIds: null,
    resource: 'all',
    date: 'all' as ReadingDateFilter,
    search: '',
    type: 'all' as const,
    tag: '',
};
const now = new Date(2026, 9, 16, 12);

test('resource options retain progress title precedence, loaded counts and separate orphan versions', () => {
    const reads = [
        {
            ...progress({ item: { id: 1, title: '', slug: '' } }),
            annotation_type: 'extra_unused_field',
        },
    ];
    const rows = [
        note({ item: { id: 1, title: 'Annotation title', slug: 'item' } }),
        note({ id: 2, item_id: 0, version_id: 201, item: { id: 0, title: 'Orphan', slug: '' } }),
        note({ id: 3, item_id: 0, version_id: 0, item: { id: 0, title: '', slug: '' } }),
    ];
    expect(buildReadingResourceOptions(rows, reads, 'Untitled resource')).toEqual([
        { key: 'version:201', title: 'Orphan', progressCount: 0, annotationCount: 1 },
        { key: 'item:1', title: 'Untitled resource', progressCount: 1, annotationCount: 1 },
    ]);
    const index = buildReadingAnnotationSearchIndex(rows);
    expect([...index.keys()]).toEqual([1]);
    expect(index.get(1)).toContain('Annotation title note');
});

test('type counts honor the tag while tag suggestions honor the type and progress ignores both', () => {
    const rows = [
        note({ id: 1, annotation_type: 'highlight', tags: ['#Alpha', 'alpha', 'Beta'] }),
        note({ id: 2, annotation_type: 'note', tags: ['Alpha'] }),
        note({ id: 3, annotation_type: 'highlight', tags: ['Gamma'] }),
        note({
            id: 4,
            item_id: 2,
            item: { id: 2, title: 'Other item', slug: 'other' },
            tags: ['Alpha'],
        }),
    ];
    const reads = [progress()];
    const before = JSON.stringify([rows, reads]);
    const selected = selectReadingActivities(
        rows,
        reads,
        { ...filters, resource: 'item:1', type: 'highlight', tag: '#ALPHA' },
        now,
    );
    expect(selected.annotations.map((row) => row.id)).toEqual([1]);
    expect(selected.progress).toEqual(reads);
    expect(selected.counts).toEqual({ all: 2, highlight: 1, note: 1, citation: 0, bookmark: 0 });
    expect(selected.tagSummaries).toEqual([
        { tag: 'Alpha', count: 1 },
        { tag: 'Beta', count: 1 },
        { tag: 'Gamma', count: 1 },
    ]);
    expect(JSON.stringify([rows, reads])).toBe(before);
});

test('a highlight with note text counts and filters as a note', () => {
    const rows = [
        note({ id: 1, annotation_type: 'highlight', selected_text: 'Marked', note: 'Mine' }),
        note({ id: 2, annotation_type: 'highlight', selected_text: 'Marked only' }),
        note({ id: 3, annotation_type: 'note', note: 'Page thought' }),
    ];
    const all = selectReadingActivities(rows, [], filters, now);
    expect(all.counts).toEqual({ all: 3, highlight: 1, note: 2, citation: 0, bookmark: 0 });
    expect(
        selectReadingActivities(rows, [], { ...filters, type: 'note' }, now).annotations.map(
            (row) => row.id,
        ),
    ).toEqual([1, 3]);
    expect(
        selectReadingActivities(rows, [], { ...filters, type: 'highlight' }, now).annotations.map(
            (row) => row.id,
        ),
    ).toEqual([2]);
});

test('server type counts keep every chip while one type is loaded', () => {
    const rows = [note({ id: 2, annotation_type: 'highlight', selected_text: 'Marked only' })];
    const selected = selectReadingActivities(
        rows,
        [],
        {
            ...filters,
            type: 'highlight',
            serverCounts: { bookmark: 1, citation: 1, highlight: 1, note: 5 },
        },
        now,
    );
    expect(selected.annotations.map((row) => row.id)).toEqual([2]);
    expect(selected.counts).toEqual({
        all: 8,
        bookmark: 1,
        citation: 1,
        highlight: 1,
        note: 5,
    });
});

test('server type counts keep every chip while only the chosen type is loaded', () => {
    const rows = [note({ id: 2, annotation_type: 'highlight', selected_text: 'Marked only' })];
    const selected = selectReadingActivities(
        rows,
        [],
        {
            ...filters,
            type: 'highlight',
            serverCounts: { bookmark: 1, citation: 1, highlight: 1, note: 5 },
        },
        now,
    );
    expect(selected.counts).toEqual({ all: 8, highlight: 1, note: 5, citation: 1, bookmark: 1 });
});

test('a selected collection requires its loaded IDs and combines them with resource and text filters', () => {
    const row = note({ citation_text: 'Distinctive source' });
    const read = {
        ...progress({ version: { id: 101, variant_label: 'Distinctive edition' } }),
        annotation_type: 'ignored_extra',
    };
    for (const collectionItemIds of [null, new Set<number>()]) {
        const selected = selectReadingActivities(
            [row],
            [read],
            { ...filters, collectionId: '7', collectionItemIds },
            now,
        );
        expect(selected.annotations).toEqual([]);
        expect(selected.progress).toEqual([]);
        expect(selected.tagSummaries).toEqual([]);
    }
    const selected = selectReadingActivities(
        [row],
        [read],
        {
            ...filters,
            collectionId: '7',
            collectionItemIds: new Set([1]),
            resource: 'item:1',
            search: '  DISTINCTIVE  ',
        },
        now,
    );
    expect(selected.annotations).toEqual([row]);
    expect(selected.progress).toEqual([read]);
    expect(
        selectReadingActivities([row], [read], { ...filters, resource: 'version:101' }, now).counts
            .all,
    ).toBe(0);
});

test.each([
    ['week', 7],
    ['month', 30],
] as const)(
    'the %s filter keeps the inclusive rolling boundary and existing future-date behavior',
    (date, days) => {
        const boundary = now.getTime() - days * 24 * 60 * 60 * 1000;
        const rows = [
            note({ id: 1, updated_at: new Date(boundary).toISOString() }),
            note({ id: 2, updated_at: new Date(boundary - 1).toISOString() }),
            note({ id: 3, updated_at: new Date(now.getTime() + 86400000).toISOString() }),
            note({ id: 4, updated_at: 'invalid' }),
            note({ id: 5, updated_at: '0000-00-00 00:00:00' }),
        ];
        expect(
            selectReadingActivities(rows, [], { ...filters, date }, now).annotations.map(
                (row) => row.id,
            ),
        ).toEqual([1, 3]);
        expect(selectReadingActivities(rows, [], filters, now).annotations).toEqual(rows);
    },
);

test('today uses the local calendar and progress uses last-read time before update time', () => {
    const rows = [
        note({ updated_at: new Date(2026, 9, 16, 23).toISOString() }),
        note({ id: 2, updated_at: new Date(2026, 9, 15, 23).toISOString() }),
    ];
    const reads = [
        progress({
            last_read_at: new Date(2026, 9, 15, 23).toISOString(),
            updated_at: now.toISOString(),
        }),
    ];
    const selected = selectReadingActivities(rows, reads, { ...filters, date: 'today' }, now);
    expect(selected.annotations.map((row) => row.id)).toEqual([1]);
    expect(selected.progress).toEqual([]);
});

test('grouping retains each sorted annotation sequence and keeps identity-free notes separate', () => {
    const rows = [
        note({ id: 1, item: { id: 1, title: 'Beta', slug: 'beta' } }),
        note({ id: 2, item: { id: 2, title: 'Alpha', slug: 'alpha' } }),
        note({ id: 3, item: { id: 1, title: 'Beta', slug: 'beta' } }),
        note({ id: 4, item_id: 0, version_id: 0, item: { id: 0, title: '', slug: '' } }),
        note({ id: 5, item_id: 0, version_id: 0, item: { id: 0, title: '', slug: '' } }),
    ];
    expect(
        groupReadingAnnotations(rows, 'Untitled').map((group) => [
            group.key,
            group.annotations.map((row) => row.id),
        ]),
    ).toEqual([
        ['item:2', [2]],
        ['item:1', [1, 3]],
        ['annotation:4', [4]],
        ['annotation:5', [5]],
    ]);
});

test('resource summaries retain first-row ties, full counts and item-only metadata links', () => {
    const rows = [
        note({ id: 1, version_id: 0 }),
        note({ id: 2, annotation_type: 'highlight', version_id: 0 }),
    ];
    const reads = [
        progress({ id: 8, version_id: 0, progress_percent: 150 }),
        progress({ id: 9, version_id: 0, progress_percent: 20 }),
    ];
    const options = buildReadingResourceOptions(rows, reads, 'Untitled');
    const summary = selectReadingResource(rows, reads, options, 'item:1', 1, 'Untitled');
    expect(summary).toMatchObject({
        key: 'item:1',
        itemPath: '/item/synthetic-resource',
        continuePath: '/item/synthetic-resource',
        recentSavedPath: '/item/synthetic-resource',
        savedCount: 2,
        visibleCount: 1,
        progressPercent: 100,
        annotationCounts: { bookmark: 0, highlight: 1, note: 1, citation: 0 },
    });
    expect(summary?.latestProgress).toBe(reads[0]);
    expect(summary?.latestAnnotation).toBe(rows[0]);
    expect(selectReadingResource(rows, reads, options, 'all', 1, 'Untitled')).toBeNull();
    expect(selectReadingResource(rows, reads, options, 'item:999', 0, 'Untitled')).toBeNull();
});

test('navigable current reads keep stable recent order up to the limit, without mutating input', () => {
    const rows = [
        progress({ id: 1, version_id: 0, item: { id: 0, title: '', slug: '' } }),
        ...[2, 3, 4, 5].map((id) => progress({ id, version_id: id === 2 ? 0 : 101 })),
    ];
    const before = JSON.stringify(rows);
    expect(selectNavigableCurrentReads(rows, 3).map((row) => row.id)).toEqual([2, 3, 4]);
    expect(
        selectNavigableCurrentReads(rows, Number.POSITIVE_INFINITY).map((row) => row.id),
    ).toEqual([2, 3, 4, 5]);
    expect(JSON.stringify(rows)).toBe(before);
});

test('a book counts as started with progress, or with saved items alone, and never twice', () => {
    const read = progress({ id: 5, item_id: 1, last_read_at: '2026-10-10 10:00:00' });
    const older = note({ id: 7, item_id: 2, version_id: 202, updated_at: '2026-10-01 10:00:00' });
    const latest = note({
        id: 8,
        item_id: 2,
        version_id: 202,
        format: 'epub',
        locator: { format: 'epub', cfi: 'epubcfi(/6/4!/4/2/1:0)', progress_percent: 37 },
        created_at: '2026-10-20 09:00:00',
        updated_at: '2026-10-20 10:00:00',
        item: { id: 2, title: 'Notes only', slug: 'notes-only' },
    });
    const alsoRead = note({ id: 9, item_id: 1 });
    const input = [older, latest, alsoRead];
    const before = JSON.stringify([read, input]);

    // Neither progress nor saved items: nothing has started.
    expect(selectCurrentReads([], [])).toEqual([]);
    // Progress only: the row itself, unchanged.
    expect(selectCurrentReads([read], [])).toEqual([read]);
    // Progress and saved items in the same book: still one read, the progress row.
    expect(selectCurrentReads([read], [alsoRead])).toEqual([read]);
    // Saved items only: a start at the latest one, newest activity first.
    const reads = selectCurrentReads([read], input);
    expect(reads.map(getCurrentReadKey)).toEqual(['saved-8', 'progress-5']);
    expect(reads[0]).toEqual({
        id: 0,
        item_id: 2,
        version_id: 202,
        format: 'epub',
        locator: latest.locator,
        progress_percent: 37,
        last_read_at: '2026-10-20 10:00:00',
        created_at: '2026-10-20 09:00:00',
        updated_at: '2026-10-20 10:00:00',
        item: latest.item,
        savedStart: latest,
    });
    expect(JSON.stringify([read, input])).toBe(before);
});

test('a start from a saved PDF page takes its place in the book, and unknown places count as 0', () => {
    const [page] = selectCurrentReads([], [note({ locator: { page: 3, page_count: 12 } })]);
    expect(page?.progress_percent).toBe(25);
    const [unknown] = selectCurrentReads([], [note({ locator: { page: 3 } })]);
    expect(unknown?.progress_percent).toBe(0);
});

test('started books feed the continue strip and the resource panel alike', () => {
    const saved = note({
        id: 4,
        item_id: 9,
        version_id: 109,
        locator: { page: 6, page_count: 12 },
        item: { id: 9, title: 'Started by a note', slug: 'started-by-a-note' },
    });
    const reads = selectCurrentReads([], [saved]);
    expect(selectNavigableCurrentReads(reads, 3).map(getCurrentReadKey)).toEqual(['saved-4']);
    const panel = selectReadingResource([saved], reads, [], 'item:9', 1, 'Untitled');
    expect(panel?.latestProgress?.savedStart).toBe(saved);
    expect(panel?.continuePath).toBe('/reader/109?reader_page=6&resume=1');
});

test('two formats of one book collapse to the most recently read row', () => {
    const epub = progress({
        id: 11,
        item_id: 3,
        version_id: 301,
        format: 'epub',
        last_read_at: '2026-10-12 10:00:00',
        item: { id: 3, title: 'Two formats', slug: 'two-formats' },
    });
    const pdf = progress({
        id: 12,
        item_id: 3,
        version_id: 302,
        format: 'pdf',
        last_read_at: '2026-10-14 10:00:00',
        item: { id: 3, title: 'Two formats', slug: 'two-formats' },
    });
    const other = progress({
        id: 13,
        item_id: 4,
        version_id: 401,
        format: 'pdf',
        last_read_at: '2026-10-13 10:00:00',
        item: { id: 4, title: 'Other book', slug: 'other-book' },
    });
    const reads = selectCurrentReads([epub, pdf, other], []);
    expect(reads).toEqual([pdf, other]);
    expect(getCurrentReadKey(reads[0]!)).toBe('progress-12');
    // An older duplicate arriving later does not displace the newest row.
    expect(selectCurrentReads([pdf, epub], [])).toEqual([pdf]);
});
