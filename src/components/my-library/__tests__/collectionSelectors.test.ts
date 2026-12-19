import { expect, test } from '@jest/globals';
import { selectWorkspaceCollections } from '../collectionSelectors';
import { collectionFixture } from '../collectionTestFixture';

const rows = () => [
    collectionFixture({ id: 1, title: 'Beta', description: 'Research', item_count: 2 }),
    collectionFixture({ id: '2', title: 'Alpha', visibility: 'public', item_count: 4 }),
    collectionFixture({ id: 3, title: 'Gamma', visibility: null, item_count: 0 }),
];

test('search counts are independent of the selected visibility and retain null visibility', () => {
    expect(selectWorkspaceCollections(rows(), '', 'private', 'recent')).toEqual({
        counts: { all: 3, public: 1, private: 1 },
        collections: [rows()[0]],
    });
    expect(selectWorkspaceCollections(rows(), ' RESEARCH ', 'all', 'recent')).toEqual({
        counts: { all: 1, public: 0, private: 1 },
        collections: [rows()[0]],
    });
});

test('title, canonical item count and visibility sorts preserve their existing order', () => {
    const ids = (sort: 'title' | 'items' | 'visibility') =>
        selectWorkspaceCollections(rows(), '', 'all', sort).collections.map(({ id }) => id);
    expect(ids('title')).toEqual(['2', 1, 3]);
    expect(ids('items')).toEqual(['2', 1, 3]);
    expect(ids('visibility')).toEqual([3, 1, '2']);
});

test('canonical activity dates and stable ties do not mutate the supplied snapshot', () => {
    const input = [
        collectionFixture({ id: 1, date_created: '2001-02-03 04:05:06', date_modified: null }),
        collectionFixture({ id: 2, date_modified: '2026-10-16 09:00:00' }),
        collectionFixture({ id: 3, date_modified: '2026-10-16 09:00:00' }),
    ];
    const before = JSON.stringify(input);
    expect(
        selectWorkspaceCollections(input, '', 'all', 'recent').collections.map(({ id }) => id),
    ).toEqual([2, 3, 1]);
    expect(JSON.stringify(input)).toBe(before);
    expect(
        selectWorkspaceCollections(
            [
                collectionFixture({ id: 1, date_modified: 'invalid', date_created: null }),
                collectionFixture({ id: 2, date_modified: null, date_created: null }),
            ],
            '',
            'all',
            'recent',
        ).collections.map(({ id }) => id),
    ).toEqual([1, 2]);
});

test('search reads a collection description as plain text, not markup', () => {
    const input = [
        collectionFixture({ id: 1, title: 'One', description: '<p>A &amp; B</p><p>Second</p>' }),
    ];
    expect(selectWorkspaceCollections(input, 'amp', 'all', 'recent').counts.all).toBe(0);
    expect(selectWorkspaceCollections(input, 'A & B Second', 'all', 'recent').counts.all).toBe(1);
});
