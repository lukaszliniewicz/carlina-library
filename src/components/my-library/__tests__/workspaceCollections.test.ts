import { expect, test } from '@jest/globals';
import { readWorkspaceCollectionItemIds, readWorkspaceCollections } from '../workspaceCollections';
import { collectionFixture } from '../collectionTestFixture';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing workspaceCollections fixture value.');
    return value;
}

const firstCollection = (value: unknown) => required(readWorkspaceCollections(value)[0]);

test('projects canonical fields, database IDs and legitimate nullable metadata', () => {
    const raw = {
        ...collectionFixture({
            id: '3',
            visibility: null,
            sharing_token: null,
            date_modified: null,
        }),
        description: null,
        ignored_provider_data: { locator: 'synthetic-opaque' },
    };
    const collection = firstCollection([raw]);
    expect(collection).toEqual({
        ...collectionFixture({
            id: '3',
            visibility: null,
            sharing_token: null,
            date_modified: null,
        }),
        description: '',
    });
    expect(collection.item_ids).not.toBe(raw.item_ids);
    expect(collection.reading_summary).not.toBe(raw.reading_summary);
});

test.each([
    { title: {} },
    { title: undefined },
    { slug: false },
    { description: [] },
    { visibility: 'unexpected' },
    { display_mode: null },
    { permalink: {} },
    { sharing_token: 42 },
    { date_created: {} },
    { date_modified: undefined },
    { item_count: '1' },
    { item_count: -1 },
    { item_count: Number.MAX_SAFE_INTEGER + 1 },
    { item_ids: undefined, items: [{ id: 1 }] },
    { item_ids: [1, 1] },
    { item_ids: ['1'] },
    { reading_summary: null },
    { reading_summary: { progress_count: '1' } },
])('rejects malformed consumed fields rather than passing them to rendering: %j', (patch) => {
    expect(() => readWorkspaceCollections([{ ...collectionFixture(), ...patch }])).toThrow(
        'Invalid workspace collection response.',
    );
});

test('validates the whole list and treats native/string representations as one identity', () => {
    expect(() =>
        readWorkspaceCollections([collectionFixture(), collectionFixture({ id: '3' })]),
    ).toThrow();
    expect(() => readWorkspaceCollections([collectionFixture(), { id: '04' }])).toThrow();
});

test('admits the requested 100-row page without accepting an oversized response', () => {
    const page = Array.from({ length: 100 }, (_, index) => collectionFixture({ id: index + 1 }));
    expect(readWorkspaceCollections(page)).toHaveLength(100);
    expect(() => readWorkspaceCollections([...page, collectionFixture({ id: 101 })])).toThrow();
});

test('summary counts and timestamps are validated with the rest of the canonical shape', () => {
    const summary = collectionFixture().reading_summary;
    for (const readingSummary of [
        { ...summary, saved_count: '2' },
        { ...summary, latest_activity_at: null },
        { ...summary, annotation_counts: { ...summary.annotation_counts, note: -1 } },
    ]) {
        expect(() =>
            readWorkspaceCollections([{ ...collectionFixture(), reading_summary: readingSummary }]),
        ).toThrow();
    }
});

test('does not revive obsolete counts, date aliases or embedded item representations', () => {
    const collection = firstCollection([
        {
            ...collectionFixture({ item_count: 0, item_ids: [] }),
            total_items: 99,
            updated_at: '2099-01-01 00:00:00',
            created_at: '2099-01-01 00:00:00',
            items: [{ id: 99 }],
        },
    ]);
    expect(collection.item_count).toBe(0);
    expect(collection.item_ids).toEqual([]);
    expect(collection).not.toHaveProperty('total_items');
    expect(collection).not.toHaveProperty('updated_at');
    expect(collection).not.toHaveProperty('items');
});

test('reading filters require the exact canonical identity and explicit ID projection', () => {
    expect(readWorkspaceCollectionItemIds({ id: '3', item_ids: [5, 8] }, '3')).toEqual([5, 8]);
    expect(readWorkspaceCollectionItemIds({ id: 3, item_ids: [] }, '3')).toEqual([]);
    for (const value of [
        { id: 4, item_ids: [5] },
        { id: 3, items: [{ id: 5 }] },
        { id: 3, item_ids: [5, 5] },
        { id: 3, item_ids: ['5'] },
    ]) {
        expect(() => readWorkspaceCollectionItemIds(value, '3')).toThrow();
    }
});
